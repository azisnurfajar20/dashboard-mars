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
                                'default' => $defaultPeriodId ?? null,
                                'required' => true,
                                'options' => $periods->pluck('name', 'id'),
                            ])
                            @include('leads._field', ['field' => 'program_id', 'label' => 'Program studi', 'options' => $programs->pluck('name', 'id')])
                            @include('leads._field', ['field' => 'school_id', 'label' => 'Sekolah asal', 'options' => $schools->pluck('name', 'id')])
                            @include('leads._field', ['field' => 'school_major', 'label' => 'Jurusan di sekolah', 'maxLength' => 120])
                            @include('leads._field', ['field' => 'graduation_year', 'label' => 'Tahun kelulusan', 'maxLength' => 4, 'inputMode' => 'numeric'])
                            @include('leads._field', ['field' => 'lead_source_id', 'label' => 'Sumber lead', 'default' => $defaultLeadSourceId ?? null, 'options' => $sources->pluck('name', 'id')])
                            @include('leads._field', [
                                'field' => 'priority',
                                'label' => 'Prioritas',
                                'default' => $defaultLeadPriority ?? 'cold',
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
                            @include('leads._field', ['field' => 'domicile', 'label' => 'Kota/Kabupaten', 'maxLength' => 120])
                            @include('leads._field', ['field' => 'province', 'label' => 'Provinsi', 'maxLength' => 120])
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

                    <div class="mb-4">
                        <label class="form-label" for="lead-marketing-notes">Catatan Marketing</label>
                        <textarea class="form-control @error('marketing_notes') is-invalid @enderror" id="lead-marketing-notes"
                                  name="marketing_notes" rows="4" maxlength="5000"
                                  @error('marketing_notes') aria-invalid="true" aria-describedby="lead-marketing-notes-error" @enderror>{{ is_string(old('marketing_notes', $lead?->marketing_notes)) ? old('marketing_notes', $lead?->marketing_notes) : '' }}</textarea>
                        @error('marketing_notes')
                            <p class="invalid-feedback" id="lead-marketing-notes-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <button class="btn btn-primary" type="submit" @disabled($periods->isEmpty())>{{ $lead ? 'Simpan perubahan' : 'Simpan lead' }}</button>
                        <a class="btn btn-outline-secondary" href="{{ $cancelUrl }}">Batal</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
