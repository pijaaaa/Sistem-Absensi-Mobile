@props(['action', 'title', 'id'])
{{-- Tombol aksi modal berada di luar <form> isi modal, jadi dihubungkan lewat atribut form="". --}}
<x-modal :title="$title" trigger="Tolak" trigger-icon="x">
    <form id="{{ $id }}" method="POST" action="{{ $action }}">
        @csrf
        <label for="{{ $id }}-reason" class="mb-1.5 block text-sm font-medium text-neutral-dark">Alasan penolakan</label>
        <textarea id="{{ $id }}-reason" name="rejection_reason" rows="3" required maxlength="1000"
            class="w-full rounded-lg border border-line px-3 py-2 text-sm" placeholder="Alasan ini dikirim ke pengaju"></textarea>
    </form>
    <x-slot:actions>
        <button type="submit" form="{{ $id }}" class="btn btn-danger">Tolak pengajuan</button>
    </x-slot:actions>
</x-modal>
