<div class="row g-4 mb-5">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header">
                <h2 class="h5 card-title mb-0">
                    <i class="bi bi-person me-2 text-primary" aria-hidden="true"></i>
                    Informasi calon mahasiswa
                </h2>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ $formAction }}">
                    @csrf
                    @if ($lead)
                        @method('PATCH')
                    @endif

                    @if ($errors->any())
                        <p class="alert alert-danger" role="alert">Data belum tersimpan. Periksa kolom yang ditandai di bawah ini.</p>
                    @endif
                    @if ($periods->isEmpty())
                        <p class="alert alert-warning" role="status">Belum ada periode penerimaan yang dapat dipilih. Hubungi administrator sebelum menyimpan lead.</p>
                    @endif

                    <fieldset class="mb-4">
                        <legend class="h5 mb-3">Informasi lead</legend>
                        <div class="row g-3">
                            @include('leads._field', ['field' => 'full_name', 'label' => 'Nama lengkap', 'required' => true, 'maxLength' => 160])
                            @include('leads._field', [
                                'field' => 'admission_period_id',
                                'label' => 'Periode penerimaan',
                                'required' => true,
                                'options' => $periods->pluck('name', 'id'),
                            ])
                            @include('leads._field', ['field' => 'program_id', 'label' => 'Program studi', 'options' => $programs->pluck('name', 'id')])
                            @include('leads._field', ['field' => 'school_id', 'label' => 'Sekolah asal', 'options' => $schools->pluck('name', 'id')])
                            @include('leads._field', ['field' => 'lead_source_id', 'label' => 'Sumber lead', 'options' => $sources->pluck('name', 'id')])
                            @include('leads._field', [
                                'field' => 'priority',
                                'label' => 'Prioritas',
                                'default' => 'cold',
                                'required' => true,
                                'options' => ['hot' => 'Hot', 'warm' => 'Warm', 'cold' => 'Cold'],
                            ])
                        </div>
                    </fieldset>

                    <fieldset class="mb-4">
                        <legend class="h5 mb-3">Kontak</legend>
                        <div class="row g-3 mb-3">
                            @include('leads._field', ['field' => 'whatsapp', 'label' => 'Nomor WhatsApp', 'type' => 'tel', 'maxLength' => 24])
                            @include('leads._field', ['field' => 'email', 'label' => 'Email', 'type' => 'email', 'maxLength' => 254])
                            @include('leads._field', ['field' => 'domicile', 'label' => 'Domisili', 'maxLength' => 120])
                        </div>

                        <input type="hidden" name="do_not_contact" value="0">
                        <div class="form-check">
                            <input @class(['form-check-input', 'is-invalid' => $errors->has('do_not_contact')])
                                   type="checkbox" id="lead-do-not-contact" name="do_not_contact" value="1"
                                   @checked(in_array(old('do_not_contact', $lead?->do_not_contact_at !== null), [true, 1, '1'], true))
                                   aria-describedby="lead-contact-help{{ $errors->has('do_not_contact') ? ' lead-contact-error' : '' }}"
                                   @error('do_not_contact') aria-invalid="true" @enderror>
                            <label class="form-check-label" for="lead-do-not-contact">Jangan hubungi lead ini</label>
                            <p class="form-text mb-0" id="lead-contact-help">Jika dicentang, tugas untuk menghubungi lead tidak dibuat. Tugas kontak yang masih terbuka akan dibatalkan.</p>
                            @error('do_not_contact')
                                <p class="invalid-feedback mb-0" id="lead-contact-error">{{ $message }}</p>
                            @enderror
                        </div>
                    </fieldset>

                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <button class="btn btn-primary" type="submit" @disabled($periods->isEmpty())>{{ $lead ? 'Simpan perubahan' : 'Simpan lead' }}</button>
                        <a class="btn btn-outline-secondary" href="{{ $cancelUrl }}">Batal</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
