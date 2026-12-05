<?php

namespace App\Services\Face;

use App\Exceptions\FaceException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class FaceServiceClient
{
    public function __construct(
        private string $url,
        private string $secret,
    ) {}

    /**
     * @return array{model_version: string, embedding: array<int, float>, dimension: int}
     */
    public function embed(string $imageBytes, string $filename = 'photo.jpg'): array
    {
        return $this->handle(fn () => $this->request($imageBytes, $filename)->post("$this->url/embed"));
    }

    /**
     * @param  array<int, float>  $embedding
     * @return array{model_version: string, score: float, threshold: float, match: bool}
     */
    public function verify(string $imageBytes, array $embedding, string $filename = 'photo.jpg'): array
    {
        return $this->handle(fn () => $this->request($imageBytes, $filename)->post("$this->url/verify", [
            'embedding' => json_encode($embedding),
        ]));
    }

    private function request(string $imageBytes, string $filename): PendingRequest
    {
        return Http::withHeaders(['x-face-secret' => $this->secret])
            ->timeout(20)
            ->attach('image', $imageBytes, $filename);
    }

    /**
     * @param  callable(): Response  $send
     * @return array<string, mixed>
     */
    private function handle(callable $send): array
    {
        try {
            $response = $send();
        } catch (ConnectionException $e) {
            // Layanan wajah mati/timeout → 502 yang sama dengan error HTTP-nya.
            throw new FaceException('face_service_error', 'Face-service tidak dapat dihubungi.', 502);
        }

        if ($response->successful()) {
            return $response->json();
        }

        $detail = $response->json('detail');

        if (in_array($detail, ['no_face', 'multiple_faces'], true)) {
            throw new FaceException($detail, status: 422);
        }

        throw new FaceException('face_service_error', "Face-service error (HTTP {$response->status()}).", 502);
    }
}
