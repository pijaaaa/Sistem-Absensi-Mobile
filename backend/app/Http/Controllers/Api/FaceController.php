<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\FaceException;
use App\Http\Controllers\Controller;
use App\Models\FaceTemplate;
use App\Services\Face\FaceServiceClient;
use App\Services\NotificationService;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FaceController extends Controller
{
    public function __construct(
        private FaceServiceClient $face,
        private NotificationService $notifier,
    ) {}

    public function enroll(Request $request): JsonResponse
    {
        $data = $request->validate([
            'photos' => ['nullable', 'array', 'min:1', 'max:10'],
            'photos.*' => ['image', 'max:5120'],
            'embeddings' => ['nullable', 'string', 'max:8000'],
            'model_version' => ['nullable', 'string', 'max:100'],
        ]);

        $employee = $request->user()->employee;

        if (! $employee) {
            return $this->error('Profil karyawan tidak ditemukan.', 422);
        }

        $embeddings = [];
        $modelVersion = $data['model_version'] ?? null;

        if (! empty($data['embeddings'])) {
            $decoded = json_decode($data['embeddings'], true);
            if (is_array($decoded)) {
                foreach ($decoded as $embedding) {
                    if (is_array($embedding) && count($embedding) >= 16) {
                        $embeddings[] = array_map('floatval', $embedding);
                    }
                }
            }
        }

        if (empty($embeddings)) {
            foreach ($request->file('photos', []) as $photo) {
                $result = $this->face->embed($photo->get(), $photo->getClientOriginalName());
                $embeddings[] = $result['embedding'];
                $modelVersion = $result['model_version'];
            }
        }

        if (empty($embeddings)) {
            return $this->error('Tidak ada sampel wajah.', 422);
        }

        $replaced = $employee->faceTemplates()->exists();

        DB::transaction(function () use ($employee, $embeddings, $modelVersion) {
            FaceTemplate::where('employee_id', $employee->id)->delete();

            foreach ($embeddings as $embedding) {
                FaceTemplate::create([
                    'employee_id' => $employee->id,
                    'embedding' => $embedding,
                    'model_version' => $modelVersion ?? config('services.face.model_version', 'sface-2021dec+yunet-2023mar'),
                ]);
            }
        });

        // Ganti wajah bisa dipakai untuk titip absen: selalu tercatat, dan atasan diberi tahu.
        AuditLogger::record($replaced ? 'face.reenrolled' : 'face.enrolled', $employee, null, ['count' => count($embeddings)]);
        if ($replaced) {
            $this->notifier->sendMany(
                $this->notifier->approversFor($employee),
                'Data wajah diperbarui',
                sprintf('%s mendaftarkan ulang data wajahnya.', $employee->name),
                ['type' => 'face_reenrolled', 'id' => $employee->id],
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Wajah berhasil didaftarkan.',
            'data' => [
                'count' => count($embeddings),
                'model_version' => $modelVersion,
            ],
        ]);
    }

    public function show(Request $request): JsonResponse
    {
        $templates = $request->user()->employee?->faceTemplates()->get() ?? collect();

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => [
                'model_version' => $templates->first()?->model_version,
                'embeddings' => $templates->pluck('embedding')->values(),
            ],
        ]);
    }

    /**
     * Hapus semua face template milik employee (bisa daftar ulang nanti).
     */
    public function destroy(Request $request): JsonResponse
    {
        $employee = $request->user()->employee;

        if (! $employee) {
            return $this->error('Profil karyawan tidak ditemukan.', 422);
        }

        $count = $employee->faceTemplates()->count();
        $employee->faceTemplates()->delete();
        if ($count > 0) {
            AuditLogger::record('face.deleted', $employee, null, ['deleted' => $count]);
        }

        return response()->json([
            'success' => true,
            'message' => $count > 0
                ? 'Template wajah berhasil dihapus.'
                : 'Tidak ada template wajah untuk dihapus.',
            'data' => ['deleted' => $count],
        ]);
    }

    public function verify(Request $request): JsonResponse
    {
        $request->validate(['photo' => ['required', 'image', 'max:5120']]);

        $employee = $request->user()->employee;

        if (! $employee) {
            return $this->error('Profil karyawan tidak ditemukan.', 422);
        }

        $templates = $employee->faceTemplates()->get();

        if ($templates->isEmpty()) {
            throw new FaceException('no_template', 'Wajah belum terdaftar.', 422);
        }

        $photo = $request->file('photo');
        $bytes = $photo->get();
        $name = $photo->getClientOriginalName();

        $best = null;

        foreach ($templates as $template) {
            $result = $this->face->verify($bytes, $template->embedding, $name);

            if ($best === null || $result['score'] > $best['score']) {
                $best = $result;
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => [
                'score' => $best['score'],
                'threshold' => $best['threshold'],
                'match' => $best['match'],
                'model_version' => $best['model_version'],
            ],
        ]);
    }

    private function error(string $message, int $status): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'errors' => (object) [],
        ], $status);
    }
}
