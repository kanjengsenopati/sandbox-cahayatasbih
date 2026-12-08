{{-- Tab PSB: Manajemen Pendaftaran Santri Baru (Terintegrasi di Modul Akademik) --}}
<div class="psb-tab-wrapper">
    <!-- Statistics Cards -->
    <div class="row g-4 mb-6">
        <div class="col-6 col-lg-3">
            <div class="card psb-stat-card h-100 border-0 shadow-sm" style="border-radius: 18px;">
                <div class="card-body d-flex align-items-center gap-4 p-4">
                    <div class="psb-stat-icon" style="background-color: #ede9fe;">
                        <i class="fas fa-users fs-4" style="color: #7c3aed;"></i>
                    </div>
                    <div class="min-w-0">
                        <div class="fs-2 fw-bolder text-slate-900 lh-1">{{ number_format($psbStats['total']) }}</div>
                        <div class="text-slate-600 fw-semibold mt-1 text-truncate" style="font-size: 12px;" title="Total Pendaftar">Total Pendaftar</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-6 col-lg-3">
            <div class="card psb-stat-card h-100 border-0 shadow-sm" style="border-radius: 18px;">
                <div class="card-body d-flex align-items-center gap-4 p-4">
                    <div class="psb-stat-icon" style="background-color: #fef3c7;">
                        <i class="fas fa-clock fs-4" style="color: #d97706;"></i>
                    </div>
                    <div class="min-w-0">
                        <div class="fs-2 fw-bolder text-slate-900 lh-1">{{ number_format($psbStats['pending']) }}</div>
                        <div class="text-slate-600 fw-semibold mt-1 text-truncate" style="font-size: 12px;" title="Menunggu Verifikasi">Menunggu Verifikasi</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-6 col-lg-3">
            <div class="card psb-stat-card h-100 border-0 shadow-sm" style="border-radius: 18px;">
                <div class="card-body d-flex align-items-center gap-4 p-4">
                    <div class="psb-stat-icon" style="background-color: #d1fae5;">
                        <i class="fas fa-check-circle fs-4" style="color: #059669;"></i>
                    </div>
                    <div class="min-w-0">
                        <div class="fs-2 fw-bolder text-slate-900 lh-1">{{ number_format($psbStats['accepted']) }}</div>
                        <div class="text-slate-600 fw-semibold mt-1 text-truncate" style="font-size: 12px;" title="Santri Diterima">Santri Diterima</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-6 col-lg-3">
            <div class="card psb-stat-card h-100 border-0 shadow-sm" style="border-radius: 18px;">
                <div class="card-body d-flex align-items-center gap-4 p-4">
                    <div class="psb-stat-icon" style="background-color: #fee2e2;">
                        <i class="fas fa-times-circle fs-4" style="color: #dc2626;"></i>
                    </div>
                    <div class="min-w-0">
                        <div class="fs-2 fw-bolder text-slate-900 lh-1">{{ number_format($psbStats['rejected']) }}</div>
                        <div class="text-slate-600 fw-semibold mt-1 text-truncate" style="font-size: 12px;" title="Ditolak">Ditolak</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Banner Info Plotting Kelas (jika ada siswa baru belum diplot) -->
    @if (($unassignedPsbCount ?? 0) > 0)
        <div class="alert bg-light-primary border border-primary border-dashed d-flex flex-wrap align-items-center justify-content-between gap-3 p-4 mb-5" style="border-radius: 16px;">
            <div class="d-flex align-items-center gap-3">
                <i class="fas fa-chalkboard-teacher fs-2 text-primary"></i>
                <div>
                    <div class="fw-bolder text-gray-900 fs-6">{{ number_format($unassignedPsbCount) }} Santri Baru Menunggu Plotting Kelas</div>
                    <div class="text-slate-600" style="font-size: 13px;">Santri yang diterima dari PSB otomatis masuk ke antrean <strong>Plotting Siswa Baru (PSB)</strong> pada Tab <strong>Migrasi Siswa</strong> untuk ditempatkan ke rombongan belajar.</div>
                </div>
            </div>
            @can('Manage Kenaikan Kelas')
                <button type="button" class="btn btn-sm btn-primary fw-bold" id="btn_jump_to_psb_plotting">
                    <i class="fas fa-arrow-right me-1"></i> Plot ke Kelas Sekarang
                </button>
            @endcan
        </div>
    @endif

    <!-- Filter Section -->
    <div class="card mb-5 border-0 shadow-sm" style="border-radius: 18px; background-color: #f8fafc;">
        <div class="card-body py-4">
            <form action="{{ route('academic.index') }}" method="GET">
                <input type="hidden" name="tab" value="psb">
                <div class="row g-3 align-items-end">
                    <div class="col-12 col-lg-3">
                        <label class="form-label fw-semibold text-slate-600 small mb-1">Cari Pendaftar</label>
                        <div class="input-group">
                            <span class="input-group-text bg-white border-end-0">
                                <i class="fas fa-search text-slate-600"></i>
                            </span>
                            <input type="text" name="search"
                                class="form-control bg-white border-start-0 ps-0"
                                placeholder="Nama, Kode, atau No. HP Wali..." value="{{ request('search') }}">
                        </div>
                    </div>

                    <div class="col-6 col-lg-2">
                        <label class="form-label fw-semibold text-slate-600 small mb-1">Tahun Ajaran</label>
                        <select name="academic_year" class="form-select bg-white">
                            <option value="">Semua Tahun</option>
                            @foreach ($academicYears as $year)
                                <option value="{{ $year->id }}" {{ request('academic_year') == $year->id ? 'selected' : '' }}>
                                    {{ $year->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-6 col-lg-2">
                        <label class="form-label fw-semibold text-slate-600 small mb-1">Unit Pendidikan</label>
                        <select name="school_id" class="form-select bg-white">
                            <option value="">Semua Unit</option>
                            @foreach ($psbSchools as $school)
                                <option value="{{ $school->id }}" {{ request('school_id') == $school->id ? 'selected' : '' }}>
                                    {{ $school->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-6 col-lg-2">
                        <label class="form-label fw-semibold text-slate-600 small mb-1">Jalur Pendaftaran</label>
                        <select name="track_type" class="form-select bg-white">
                            <option value="">Semua Jalur</option>
                            @foreach ($psbTrackTypes as $key => $label)
                                <option value="{{ $key }}" {{ request('track_type') == $key ? 'selected' : '' }}>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-6 col-lg-2">
                        <label class="form-label fw-semibold text-slate-600 small mb-1">Status Seleksi</label>
                        <select name="status" class="form-select bg-white">
                            <option value="">Semua Status</option>
                            @foreach ($psbStatuses as $key => $label)
                                <option value="{{ $key }}" {{ request('status') == $key ? 'selected' : '' }}>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-12 col-lg-1">
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary flex-grow-1" title="Terapkan Filter">
                                <i class="fas fa-filter"></i>
                            </button>
                            <a href="{{ route('academic.index', ['tab' => 'psb']) }}" class="btn btn-light" title="Reset Filter">
                                <i class="fas fa-redo"></i>
                            </a>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Registration Table with Expandable Detail Panel -->
    <div class="d-flex align-items-center justify-content-between mb-4">
        <h3 class="typography-h2 m-0 text-truncate" title="Daftar Pendaftaran PSB">Daftar Pendaftaran PSB</h3>
        <span class="badge badge-light-primary fs-7 fw-bold">
            {{ $psbRegistrations->total() }} Data
        </span>
    </div>

    <div class="table-responsive">
        <table class="table align-middle table-row-dashed psb-table w-100">
            <thead>
                <tr class="text-start text-slate-600 fw-bolder fs-7 text-uppercase gs-0">
                    <th>Info Pendaftaran</th>
                    <th>Calon Santri</th>
                    <th>Jalur &amp; Unit</th>
                    <th>Status Seleksi</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($psbRegistrations as $reg)
                    @php
                        $isExpandedDefault = !empty($psbExpandId) && (string) $psbExpandId === (string) $reg->id;
                        $genderRaw = strtoupper(trim((string) ($reg->gender ?? '')));
                        $genderLabel = ($genderRaw === 'L' || $genderRaw === 'LAKI-LAKI')
                            ? 'Laki-laki'
                            : (($genderRaw === 'P' || $genderRaw === 'PEREMPUAN') ? 'Perempuan' : '-');
                        $isFemale = $genderLabel === 'Perempuan';
                        $trackType = $reg->track->registration_type ?? 'UMUM';
                        $schoolName = $reg->track->school->name ?? ($reg->track->school->type ?? '-');
                        $schoolType = $reg->track->school->type ?? '-';
                        $academicYearName = $reg->track->ppdbWave->academicYear->name ?? '-';
                        $waveName = $reg->track->ppdbWave->name ?? '-';
                        $badgeClass = match ($trackType) {
                            'JAMAAH' => 'badge-track-jamaah',
                            'ALUMNI' => 'badge-track-alumni',
                            default => 'badge-track-umum',
                        };
                        $status = strtoupper($reg->status ?? 'DRAFT');
                        $statusBadge = match ($status) {
                            'SUBMITTED' => 'badge-status-submitted',
                            'VERIFIED' => 'badge-status-verified',
                            'ACCEPTED' => 'badge-status-accepted',
                            'REJECTED' => 'badge-status-rejected',
                            default => 'badge-status-draft',
                        };
                        $statusLabel = match ($status) {
                            'SUBMITTED' => 'Menunggu',
                            'VERIFIED' => 'Terverifikasi',
                            'ACCEPTED' => 'Diterima',
                            'REJECTED' => 'Ditolak',
                            default => 'Draft',
                        };
                        $statusIcon = match ($status) {
                            'SUBMITTED' => 'fa-hourglass-half',
                            'VERIFIED' => 'fa-clipboard-check',
                            'ACCEPTED' => 'fa-check-circle',
                            'REJECTED' => 'fa-times-circle',
                            default => 'fa-edit',
                        };
                        $rawPhone = preg_replace('/[^0-9]/', '', (string) ($reg->parent_phone ?: ($reg->user->phone ?? '')));
                        $waPhone = $rawPhone
                            ? (str_starts_with($rawPhone, '0') ? '62' . substr($rawPhone, 1) : (str_starts_with($rawPhone, '62') ? $rawPhone : '62' . $rawPhone))
                            : null;
                        $fullAddress = collect([
                            $reg->address_street,
                            ($reg->rt || $reg->rw) ? 'RT ' . ($reg->rt ?: '-') . '/RW ' . ($reg->rw ?: '-') : null,
                            $reg->village,
                            $reg->district,
                            $reg->city,
                            $reg->postal_code,
                        ])->filter()->implode(', ');
                        $birthInfo = collect([
                            $reg->birth_place,
                            $reg->birth_date ? \Carbon\Carbon::parse($reg->birth_date)->translatedFormat('d M Y') : null,
                        ])->filter()->implode(', ');
                        $resolveDocUrl = function (?string $path) {
                            if (!$path) return null;
                            if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
                                return $path;
                            }
                            $psbBase = rtrim((string) config('services.psb.base_url', 'https://psb.cahayatasbih.or.id'), '/');
                            $cleanPath = ltrim($path, '/');
                            if (!str_starts_with($cleanPath, 'storage/')) {
                                $cleanPath = 'storage/' . $cleanPath;
                            }
                            return $psbBase . '/' . $cleanPath;
                        };
                        $kkUrl = $resolveDocUrl($reg->family_card_file ?? null);
                        $akteUrl = $resolveDocUrl($reg->birth_certificate_file ?? null);
                        $ktaUrl = $resolveDocUrl($reg->kta ?? ($reg->user->kta ?? null));
                    @endphp
                    <tr class="psb-row {{ $isExpandedDefault ? 'is-expanded' : '' }}"
                        data-target="psb-detail-{{ $reg->id }}"
                        aria-expanded="{{ $isExpandedDefault ? 'true' : 'false' }}">
                        <td>
                            <div class="fw-bold text-dark">{{ $reg->registration_code ?? 'N/A' }}</div>
                            <div class="text-slate-600 small">
                                <i class="fas fa-calendar-alt me-1"></i>
                                {{ $reg->created_at ? $reg->created_at->format('d M Y') : '-' }}
                                &bull; {{ $academicYearName }}
                            </div>
                        </td>

                        <td>
                            <div class="d-flex align-items-center gap-3">
                                <div class="psb-santri-avatar {{ $isFemale ? 'female' : '' }}">
                                    {{ strtoupper(substr($reg->name ?? 'X', 0, 1)) }}
                                </div>
                                <div>
                                    <div class="fw-bold text-slate-900">{{ $reg->name ?? '-' }}</div>
                                    <div class="text-slate-600 small">
                                        {{ $genderLabel }}
                                        @if ($reg->origin_school)
                                            &bull; {{ $reg->origin_school }}
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </td>

                        <td>
                            <span class="badge {{ $badgeClass }} px-3 py-2 fw-semibold">
                                {{ $schoolType }} - {{ ucfirst(strtolower($trackType)) }}
                            </span>
                        </td>

                        <td>
                            <span class="badge {{ $statusBadge }} px-3 py-2">
                                <i class="fas {{ $statusIcon }} me-1"></i>
                                {{ $statusLabel }}
                            </span>
                        </td>

                        <td class="text-end">
                            <button type="button"
                                class="btn btn-sm btn-light-primary btn-psb-expand d-inline-flex align-items-center gap-2"
                                data-target="psb-detail-{{ $reg->id }}"
                                aria-expanded="{{ $isExpandedDefault ? 'true' : 'false' }}"
                                title="Buka / Tutup Detail">
                                <span class="d-none d-sm-inline">Detail</span>
                                <i class="fas fa-chevron-down psb-expand-chevron fs-7"></i>
                            </button>
                        </td>
                    </tr>

                    <!-- Expandable Detail Panel (Opsi A: 2 Kartu Lega + Bar Aksi & Dokumen) -->
                    <tr class="psb-detail-row {{ $isExpandedDefault ? '' : 'd-none' }}" id="psb-detail-{{ $reg->id }}">
                        <td colspan="5">
                            @php
                                $childOrderText = $reg->child_order ? ('Anak ke-' . $reg->child_order) : '-';
                                $heightText = $reg->height_cm ? ($reg->height_cm . ' cm') : '-';
                                $weightText = $reg->weight_kg ? ($reg->weight_kg . ' kg') : '-';
                                $physicalSummary = $childOrderText . ' · ' . $heightText . ' · ' . $weightText;
                            @endphp
                            <div class="psb-detail-panel">
                                <div class="row g-4">
                                    <!-- Kartu 1: Data Calon Santri & Fisik -->
                                    <div class="col-12 col-lg-6">
                                        <div class="psb-subcard h-100">
                                            <div class="psb-subcard-header">
                                                <span class="psb-detail-section-title mb-0 text-truncate" title="Data Calon Santri & Fisik">
                                                    <i class="fas fa-user-graduate text-primary"></i>
                                                    Data Calon Santri &amp; Fisik
                                                </span>
                                                @if ($reg->nik)
                                                    <span class="badge bg-light-primary text-primary fw-semibold fs-8 shrink-0">NIK Terisi</span>
                                                @endif
                                            </div>
                                            <div class="psb-field-grid">
                                                <div class="psb-field-item">
                                                    <div class="psb-field-label">NISN / NIK</div>
                                                    <div class="psb-field-value font-monospace">{{ $reg->nisn ?: '-' }} / {{ $reg->nik ?: '-' }}</div>
                                                </div>
                                                <div class="psb-field-item">
                                                    <div class="psb-field-label">Tempat, Tgl Lahir</div>
                                                    <div class="psb-field-value">{{ $birthInfo ?: '-' }}</div>
                                                </div>
                                                <div class="psb-field-item">
                                                    <div class="psb-field-label">Anak Ke · TB · BB</div>
                                                    <div class="psb-field-value">{{ $physicalSummary }}</div>
                                                </div>
                                                <div class="psb-field-item">
                                                    <div class="psb-field-label">Asal Sekolah</div>
                                                    <div class="psb-field-value">{{ $reg->origin_school ?: '-' }}</div>
                                                </div>
                                                <div class="psb-field-item psb-field-full pt-2 border-top border-dashed">
                                                    <div class="psb-field-label">Alamat Lengkap</div>
                                                    <div class="psb-field-value lh-base">{{ $fullAddress ?: '-' }}</div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Kartu 2: Data Orang Tua & Wali -->
                                    <div class="col-12 col-lg-6">
                                        <div class="psb-subcard h-100">
                                            <div class="psb-subcard-header">
                                                <span class="psb-detail-section-title mb-0 text-truncate" title="Data Orang Tua & Wali">
                                                    <i class="fas fa-users text-primary"></i>
                                                    Data Orang Tua &amp; Wali
                                                </span>
                                                @if ($trackType === 'JAMAAH' || $reg->is_mdti_member || $reg->mdti_branch)
                                                    <span class="badge badge-track-jamaah fw-semibold fs-8 shrink-0">Jamaah MDTI</span>
                                                @endif
                                            </div>
                                            <div class="psb-field-grid">
                                                <div class="psb-field-item">
                                                    <div class="psb-field-label">No. Kartu Keluarga</div>
                                                    <div class="psb-field-value font-monospace">{{ $reg->kk_number ?: '-' }}</div>
                                                </div>
                                                <div class="psb-field-item">
                                                    <div class="psb-field-label">Akun Wali &amp; No. HP</div>
                                                    <div class="psb-field-value">
                                                        {{ $reg->user->name ?? '-' }} · {{ $reg->parent_phone ?: ($reg->user->phone ?? '-') }}
                                                    </div>
                                                </div>
                                                <div class="psb-field-item">
                                                    <div class="psb-field-label">Nama Ayah</div>
                                                    <div class="psb-field-value">{{ $reg->father_name ?: '-' }}</div>
                                                    @if ($reg->father_job)
                                                        <div class="psb-field-sub">{{ $reg->father_job }}</div>
                                                    @endif
                                                </div>
                                                <div class="psb-field-item">
                                                    <div class="psb-field-label">Nama Ibu</div>
                                                    <div class="psb-field-value">{{ $reg->mother_name ?: '-' }}</div>
                                                    @if ($reg->mother_job)
                                                        <div class="psb-field-sub">{{ $reg->mother_job }}</div>
                                                    @endif
                                                </div>
                                                @if ($trackType === 'JAMAAH' || $reg->is_mdti_member || $reg->mdti_branch)
                                                    <div class="psb-field-item psb-field-full pt-2 border-top border-dashed">
                                                        <div class="psb-field-label">Cabang / Kelompok Jamaah MDTI</div>
                                                        <div class="psb-field-value">
                                                            {{ $reg->mdti_branch ?: ($reg->user->member_branch ?? '-') }}
                                                            @if ($reg->mdti_group || ($reg->user->member_group ?? null))
                                                                · {{ $reg->mdti_group ?: $reg->user->member_group }}
                                                            @endif
                                                        </div>
                                                    </div>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Bottom Action & Document Bar -->
                                <div class="psb-action-bar">
                                    <div class="d-flex flex-wrap align-items-center gap-2">
                                        <span class="psb-meta-pill">
                                            <i class="fas fa-school text-primary me-1"></i>
                                            {{ $schoolName }} · {{ $waveName }}
                                        </span>
                                        <span class="psb-meta-pill psb-meta-pill-muted">
                                            {{ $academicYearName }} · {{ $reg->track->name ?? ucfirst(strtolower($trackType)) }}
                                        </span>
                                    </div>
                                    <div class="d-flex flex-wrap align-items-center gap-2">
                                        @if ($kkUrl)
                                            <a href="{{ $kkUrl }}" target="_blank" rel="noopener" class="btn btn-sm btn-light-info fw-semibold">
                                                <i class="fas fa-id-card me-1"></i> Lihat KK
                                            </a>
                                        @endif
                                        @if ($akteUrl)
                                            <a href="{{ $akteUrl }}" target="_blank" rel="noopener" class="btn btn-sm btn-light-info fw-semibold">
                                                <i class="fas fa-file-pdf me-1"></i> Akta Kelahiran
                                            </a>
                                        @endif
                                        @if ($ktaUrl)
                                            <a href="{{ $ktaUrl }}" target="_blank" rel="noopener" class="btn btn-sm btn-light-primary fw-semibold">
                                                <i class="fas fa-address-card me-1"></i> Lihat KTA
                                            </a>
                                        @endif
                                        @if ($waPhone)
                                            <a href="https://wa.me/{{ $waPhone }}" target="_blank" rel="noopener" class="btn btn-sm btn-success fw-semibold">
                                                <i class="fab fa-whatsapp me-1"></i> Hubungi Wali
                                            </a>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="text-center py-10">
                            <div class="d-flex flex-column align-items-center">
                                <i class="fas fa-folder-open fs-2x text-slate-600 mb-3"></i>
                                <span class="text-slate-600 fw-semibold">Tidak ada data pendaftaran PSB</span>
                                @if (request()->hasAny(['search', 'academic_year', 'school_id', 'school_level', 'track_type', 'status']))
                                    <a href="{{ route('academic.index', ['tab' => 'psb']) }}" class="btn btn-sm btn-light mt-3">
                                        Reset Filter
                                    </a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <!-- Pagination -->
    <div class="d-flex justify-content-between align-items-center flex-wrap mt-5">
        <div class="text-slate-600 small">
            Menampilkan {{ $psbRegistrations->firstItem() ?? 0 }} - {{ $psbRegistrations->lastItem() ?? 0 }}
            dari {{ $psbRegistrations->total() }} data
        </div>
        <div>
            {{ $psbRegistrations->appends(['tab' => 'psb'])->links() }}
        </div>
    </div>
</div>
