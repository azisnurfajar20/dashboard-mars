<form method="POST" action="{{ route('marketing.pipeline.stage', $lead->id) }}" data-stage-form>
    @csrf
    @method('PATCH')
    <div class="mb-2">
        <label for="lead-stage-{{ $lead->id }}" class="form-label">Tahap tujuan</label>
        <select class="form-select form-select-sm" name="stage" id="lead-stage-{{ $lead->id }}" required>
            @unless (isset($stages[$lead->pipelineStage()]))
                <option value="">Pilih tahap</option>
            @endunless
            @foreach ($stages as $stageKey => $label)
                <option value="{{ $stageKey }}" @selected($lead->pipelineStage() === $stageKey)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="mb-2">
        <label for="lead-stage-reason-{{ $lead->id }}" class="form-label">Catatan perubahan</label>
        <input id="lead-stage-reason-{{ $lead->id }}" class="form-control form-control-sm" name="reason" maxlength="1000">
    </div>
    <div class="form-check mb-2">
        <input type="checkbox" class="form-check-input" id="lead-confirm-registration-{{ $lead->id }}" name="registration_confirmed" value="1">
        <label class="form-check-label small" for="lead-confirm-registration-{{ $lead->id }}">Pendaftaran sudah dikonfirmasi (Registered)</label>
    </div>
    <button type="submit" class="btn btn-sm btn-primary">Simpan tahap</button>
</form>
