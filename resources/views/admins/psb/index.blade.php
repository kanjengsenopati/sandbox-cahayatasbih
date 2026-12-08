@extends('layouts.master', ['title' => 'Manajemen PSB'])

@push('css')
    <style>
        /* PSB Module Custom Styles */
        .psb-stat-card {
            border-radius: 12px;
            border: none;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .psb-stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
        }

        .psb-stat-card .stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .psb-stat-card .stat-value {
            font-size: 1.75rem;
            font-weight: 700;
            line-height: 1.2;
        }

        .psb-stat-card .stat-label {
            font-size: 0.85rem;
            color: #7e8299;
        }

        /* Track Type Badges */
        .badge-track-umum {
            background-color: #f1f3f5;
            color: #495057;
        }

        .badge-track-jamaah {
            background-color: #e6fcf5;
            color: #0ca678;
        }

        .badge-track-alumni {
            background-color: #f3f0ff;
            color: #7c3aed;
        }

        /* Status Badges */
        .badge-status-draft {
            background-color: #f8f9fa;
            color: #6c757d;
        }

        .badge-status-submitted {
            background-color: #fff3cd;
            color: #856404;
        }

        .badge-status-verified {
            background-color: #cce5ff;
            color: #004085;
        }

        .badge-status-accepted {
            background-color: #d4edda;
            color: #155724;
        }

        .badge-status-rejected {
            background-color: #f8d7da;
            color: #721c24;
        }

        /* Payment Status Badges */
        .badge-payment-paid {
            background-color: #d4edda;
            color: #155724;
        }

        .badge-payment-unpaid {
            background-color: #f8d7da;
            color: #721c24;
        }

        .badge-payment-free {
            background-color: #e2e3e5;
            color: #383d41;
        }

        /* Modern Table Styling */
        .psb-table thead th {
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-weight: 600;
            color: #7e8299;
            padding: 1rem 0.75rem;
            white-space: nowrap;
        }

        .psb-table tbody td {
            vertical-align: middle;
            padding: 1rem 0.75rem;
        }

        .psb-table tbody tr {
            transition: background-color 0.15s ease;
        }

        .psb-table tbody tr:hover {
            background-color: #f9fafb;
        }

        /* Santri Info Cell */
        .santri-cell {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .santri-avatar {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            background: linear-gradient(135deg, #8a63d2 0%, #6366f1 100%);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            font-size: 0.875rem;
        }

        .santri-avatar.female {
            background: linear-gradient(135deg, #ec4899 0%, #f472b6 100%);
        }

        .santri-name {
            font-weight: 600;
            color: #1f2937;
            margin-bottom: 2px;
        }

        .santri-gender {
            font-size: 0.75rem;
            color: #9ca3af;
        }

        /* Filter Card */
        .filter-card {
            border-radius: 12px;
            border: 1px solid #e9ecef;
        }

        .filter-select {
            border-radius: 8px !important;
            border-color: #e9ecef !important;
            font-size: 0.875rem;
        }

        .search-input {
            border-radius: 8px !important;
            border-color: #e9ecef !important;
        }

        /* Responsive adjustments */
        @media (max-width: 768px) {
            .stat-cards-row {
                gap: 1rem;
            }

            .psb-stat-card .stat-value {
                font-size: 1.5rem;
            }
        }

        /* Expandable Row & Panel */
        .psb-row {
            cursor: pointer;
        }

        .psb-row.is-expanded {
            background-color: #f8fafc;
        }

        .btn-expand-toggle .expand-chevron {
            transition: transform 0.2s ease;
        }

        .psb-row.is-expanded .btn-expand-toggle .expand-chevron {
            transform: rotate(180deg);
        }

        .psb-detail-row > td {
            padding: 0 0.75rem 1.25rem 0.75rem !important;
            border-bottom: 1px solid #e2e8f0;
            background-color: #f8fafc;
        }

        .psb-detail-panel {
            background: #ffffff;
            border-radius: 16px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.04);
            padding: 1.25rem;
        }

        .psb-detail-section-title {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: -0.015em;
            color: #475569;
            margin-bottom: 0.75rem;
            display: flex;
            align-items: center;
            gap: 0.4rem;
        }

        .psb-kv-list {
            display: grid;
            gap: 0.45rem;
        }

        .psb-kv-item {
            display: flex;
            justify-content: space-between;
            gap: 0.75rem;
            font-size: 13px;
            line-height: 1.4;
            padding-bottom: 0.4rem;
            border-bottom: 1px dashed #e2e8f0;
        }

        .psb-kv-item:last-child {
            border-bottom: none;
            padding-bottom: 0;
        }

        .psb-kv-label {
            color: #475569;
            font-weight: 500;
            flex-shrink: 0;
        }

        .psb-kv-value {
            color: #1e293b;
            font-weight: 600;
            text-align: right;
            word-break: break-word;
        }
    </style>
@endpush

@section('content')
    <div class="content d-flex flex-column flex-column-fluid" id="kt_content">
        <!-- Page Header -->
        <div class="toolbar" id="kt_toolbar">
            <div id="kt_toolbar_container" class="container-fluid d-flex flex-stack">
                <div class="page-title d-flex align-items-center flex-wrap me-3 mb-5 mb-lg-0">
                    <h1 class="d-flex text-dark fw-bolder fs-3 align-items-center my-1">
                        <i class="fas fa-user-graduate me-3 text-primary"></i>
                        Manajemen PSB (Penerimaan Santri Baru)
                    </h1>
                </div>
            </div>
        </div>

        <div class="post d-flex flex-column-fluid" id="kt_post">
            <div id="kt_content_container" class="container-xxl">

                <!-- Statistics Cards -->
                <div class="row g-4 mb-6 stat-cards-row">
                    <!-- Total Pendaftar -->
                    <div class="col-6 col-lg-3">
                        <div class="card psb-stat-card h-100">
                            <div class="card-body d-flex align-items-center gap-4">
                                <div class="stat-icon" style="background-color: #ede9fe;">
                                    <i class="fas fa-users text-purple fs-4" style="color: #7c3aed;"></i>
                                </div>
                                <div>
                                    <div class="stat-value">{{ number_format($stats['total']) }}</div>
                                    <div class="stat-label">Total Pendaftar</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Menunggu Verifikasi -->
                    <div class="col-6 col-lg-3">
                        <div class="card psb-stat-card h-100">
                            <div class="card-body d-flex align-items-center gap-4">
                                <div class="stat-icon" style="background-color: #fef3c7;">
                                    <i class="fas fa-clock fs-4" style="color: #d97706;"></i>
                                </div>
                                <div>
                                    <div class="stat-value">{{ number_format($stats['pending']) }}</div>
                                    <div class="stat-label">Menunggu Verifikasi</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Santri Diterima -->
                    <div class="col-6 col-lg-3">
                        <div class="card psb-stat-card h-100">
                            <div class="card-body d-flex align-items-center gap-4">
                                <div class="stat-icon" style="background-color: #d1fae5;">
                                    <i class="fas fa-check-circle fs-4" style="color: #059669;"></i>
                                </div>
                                <div>
                                    <div class="stat-value">{{ number_format($stats['accepted']) }}</div>
                                    <div class="stat-label">Santri Diterima</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Ditolak -->
                    <div class="col-6 col-lg-3">
                        <div class="card psb-stat-card h-100">
                            <div class="card-body d-flex align-items-center gap-4">
                                <div class="stat-icon" style="background-color: #fee2e2;">
                                    <i class="fas fa-times-circle fs-4" style="color: #dc2626;"></i>
                                </div>
                                <div>
                                    <div class="stat-value">{{ number_format($stats['rejected']) }}</div>
                                    <div class="stat-label">Ditolak</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Filter Section -->
                <div class="card filter-card mb-5">
                    <div class="card-body py-4">
                        <form action="{{ route('psb.index') }}" method="GET">
                            <div class="row g-3 align-items-end">
                                <!-- Search Input -->
                                <div class="col-12 col-lg-3">
                                    <label class="form-label text-muted small">Cari Pendaftar</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-white border-end-0">
                                            <i class="fas fa-search text-muted"></i>
                                        </span>
                                        <input type="text" name="search"
                                            class="form-control search-input border-start-0 ps-0"
                                            placeholder="Nama, Kode, atau No. HP Wali..." value="{{ request('search') }}">
                                    </div>
                                </div>

                                <!-- Academic Year Filter -->
                                <div class="col-6 col-lg-2">
                                    <label class="form-label text-muted small">Tahun Ajaran</label>
                                    <select name="academic_year" class="form-select filter-select">
                                        <option value="">Semua Tahun</option>
                                        @foreach ($academicYears as $year)
                                            <option value="{{ $year->id }}"
                                                {{ request('academic_year') == $year->id ? 'selected' : '' }}>
                                                {{ $year->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <!-- School Unit Filter (Dynamic) -->
                                <div class="col-6 col-lg-2">
                                    <label class="form-label text-muted small">Unit Pendidikan</label>
                                    <select name="school_id" class="form-select filter-select">
                                        <option value="">Semua Unit</option>
                                        @foreach ($schools as $school)
                                            <option value="{{ $school->id }}"
                                                {{ request('school_id') == $school->id ? 'selected' : '' }}>
                                                {{ $school->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <!-- Track Type Filter -->
                                <div class="col-6 col-lg-2">
                                    <label class="form-label text-muted small">Jalur Pendaftaran</label>
                                    <select name="track_type" class="form-select filter-select">
                                        <option value="">Semua Jalur</option>
                                        @foreach ($trackTypes as $key => $label)
                                            <option value="{{ $key }}"
                                                {{ request('track_type') == $key ? 'selected' : '' }}>
                                                {{ $label }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <!-- Status Filter -->
                                <div class="col-6 col-lg-2">
                                    <label class="form-label text-muted small">Status Seleksi</label>
                                    <select name="status" class="form-select filter-select">
                                        <option value="">Semua Status</option>
                                        @foreach ($statuses as $key => $label)
                                            <option value="{{ $key }}"
                                                {{ request('status') == $key ? 'selected' : '' }}>
                                                {{ $label }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <!-- Filter Buttons -->
                                <div class="col-12 col-lg-1">
                                    <div class="d-flex gap-2">
                                        <button type="submit" class="btn btn-primary flex-grow-1">
                                            <i class="fas fa-filter"></i>
                                        </button>
                                        <a href="{{ route('psb.index') }}" class="btn btn-light">
                                            <i class="fas fa-redo"></i>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Registration Table -->
                <div class="card">
                    <div class="card-header border-0 pt-6">
                        <div class="card-title">
                            <h3 class="fw-bold m-0">Daftar Pendaftaran PSB</h3>
                        </div>
                        <div class="card-toolbar">
                            <span class="badge badge-light-primary fs-7">
                                {{ $registrations->total() }} Data
                            </span>
                        </div>
                    </div>
                    <div class="card-body pt-0">
                        <div class="table-responsive">
                            <table class="table align-middle table-row-dashed psb-table">
                                <thead>
                                    <tr>
                                        <th>Info Pendaftaran</th>
                                        <th>Calon Santri</th>
                                        <th>Jalur & Unit</th>
                                        <th>Status Seleksi</th>
                                        <th class="text-end">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($registrations as $reg)
                                        @php
                                            $isExpandedDefault = !empty($expandId) && (string) $expandId === (string) $reg->id;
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
                                            data-target="detail-{{ $reg->id }}"
                                            aria-expanded="{{ $isExpandedDefault ? 'true' : 'false' }}">
                                            <!-- Info Pendaftaran -->
                                            <td>
                                                <div>
                                                    <div class="fw-bold text-dark">{{ $reg->registration_code ?? 'N/A' }}
                                                    </div>
                                                    <div class="text-muted small">
                                                        <i class="fas fa-calendar-alt me-1"></i>
                                                        {{ $reg->created_at ? $reg->created_at->format('d M Y') : '-' }}
                                                        &bull; {{ $academicYearName }}
                                                    </div>
                                                </div>
                                            </td>

                                            <!-- Calon Santri -->
                                            <td>
                                                <div class="santri-cell">
                                                    <div class="santri-avatar {{ $isFemale ? 'female' : '' }}">
                                                        {{ strtoupper(substr($reg->name ?? 'X', 0, 1)) }}
                                                    </div>
                                                    <div>
                                                        <div class="santri-name">{{ $reg->name ?? '-' }}</div>
                                                        <div class="santri-gender">
                                                            {{ $genderLabel }}
                                                            @if ($reg->origin_school)
                                                                &bull; {{ $reg->origin_school }}
                                                            @endif
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>

                                            <!-- Jalur & Unit -->
                                            <td>
                                                <span class="badge {{ $badgeClass }} px-3 py-2 fw-semibold">
                                                    {{ $schoolType }} - {{ ucfirst(strtolower($trackType)) }}
                                                </span>
                                            </td>

                                            <!-- Status Seleksi -->
                                            <td>
                                                <span class="badge {{ $statusBadge }} px-3 py-2">
                                                    <i class="fas {{ $statusIcon }} me-1"></i>
                                                    {{ $statusLabel }}
                                                </span>
                                            </td>

                                            <!-- Aksi Expand -->
                                            <td class="text-end">
                                                <button type="button"
                                                    class="btn btn-sm btn-light-primary btn-expand-toggle d-inline-flex align-items-center gap-2"
                                                    data-target="detail-{{ $reg->id }}"
                                                    aria-expanded="{{ $isExpandedDefault ? 'true' : 'false' }}"
                                                    title="Buka / Tutup Detail">
                                                    <span class="d-none d-sm-inline">Detail</span>
                                                    <i class="fas fa-chevron-down expand-chevron fs-7"></i>
                                                </button>
                                            </td>
                                        </tr>

                                        <!-- Expandable Detail Panel -->
                                        <tr class="psb-detail-row {{ $isExpandedDefault ? '' : 'd-none' }}"
                                            id="detail-{{ $reg->id }}">
                                            <td colspan="5">
                                                <div class="psb-detail-panel">
                                                    <div class="row g-4">
                                                        <!-- Kolom 1: Identitas & Fisik Santri -->
                                                        <div class="col-12 col-lg-4">
                                                            <div class="psb-detail-section-title">
                                                                <i class="fas fa-user-graduate text-primary"></i>
                                                                Data Calon Santri &amp; Fisik
                                                            </div>
                                                            <div class="psb-kv-list">
                                                                <div class="psb-kv-item">
                                                                    <span class="psb-kv-label">NISN / NIK</span>
                                                                    <span class="psb-kv-value">{{ $reg->nisn ?: '-' }} / {{ $reg->nik ?: '-' }}</span>
                                                                </div>
                                                                <div class="psb-kv-item">
                                                                    <span class="psb-kv-label">Tempat, Tgl Lahir</span>
                                                                    <span class="psb-kv-value">{{ $birthInfo ?: '-' }}</span>
                                                                </div>
                                                                <div class="psb-kv-item">
                                                                    <span class="psb-kv-label">Anak Ke / Tinggi / Berat</span>
                                                                    <span class="psb-kv-value">
                                                                        Anak ke-{{ $reg->child_order ?: '-' }}
                                                                        / {{ $reg->height_cm ? $reg->height_cm . ' cm' : '-' }}
                                                                        / {{ $reg->weight_kg ? $reg->weight_kg . ' kg' : '-' }}
                                                                    </span>
                                                                </div>
                                                                <div class="psb-kv-item">
                                                                    <span class="psb-kv-label">Asal Sekolah</span>
                                                                    <span class="psb-kv-value">{{ $reg->origin_school ?: '-' }}</span>
                                                                </div>
                                                                <div class="psb-kv-item">
                                                                    <span class="psb-kv-label">Alamat</span>
                                                                    <span class="psb-kv-value">{{ $fullAddress ?: '-' }}</span>
                                                                </div>
                                                            </div>
                                                        </div>

                                                        <!-- Kolom 2: Data Orang Tua & Wali -->
                                                        <div class="col-12 col-lg-4">
                                                            <div class="psb-detail-section-title">
                                                                <i class="fas fa-users text-primary"></i>
                                                                Data Orang Tua &amp; Wali
                                                            </div>
                                                            <div class="psb-kv-list">
                                                                <div class="psb-kv-item">
                                                                    <span class="psb-kv-label">No. Kartu Keluarga</span>
                                                                    <span class="psb-kv-value">{{ $reg->kk_number ?: '-' }}</span>
                                                                </div>
                                                                <div class="psb-kv-item">
                                                                    <span class="psb-kv-label">Nama Ayah</span>
                                                                    <span class="psb-kv-value">
                                                                        {{ $reg->father_name ?: '-' }}
                                                                        @if ($reg->father_job)
                                                                            <span class="text-muted fw-normal">({{ $reg->father_job }})</span>
                                                                        @endif
                                                                    </span>
                                                                </div>
                                                                <div class="psb-kv-item">
                                                                    <span class="psb-kv-label">Nama Ibu</span>
                                                                    <span class="psb-kv-value">
                                                                        {{ $reg->mother_name ?: '-' }}
                                                                        @if ($reg->mother_job)
                                                                            <span class="text-muted fw-normal">({{ $reg->mother_job }})</span>
                                                                        @endif
                                                                    </span>
                                                                </div>
                                                                <div class="psb-kv-item">
                                                                    <span class="psb-kv-label">Akun Wali / No. HP</span>
                                                                    <span class="psb-kv-value">
                                                                        {{ $reg->user->name ?? '-' }}
                                                                        &bull; {{ $reg->parent_phone ?: ($reg->user->phone ?? '-') }}
                                                                    </span>
                                                                </div>
                                                                @if ($trackType === 'JAMAAH' || $reg->is_mdti_member || $reg->mdti_branch)
                                                                    <div class="psb-kv-item">
                                                                        <span class="psb-kv-label">Jamaah MDTI</span>
                                                                        <span class="psb-kv-value">
                                                                            {{ $reg->mdti_branch ?: ($reg->user->member_branch ?? '-') }}
                                                                            @if ($reg->mdti_group || ($reg->user->member_group ?? null))
                                                                                / {{ $reg->mdti_group ?: $reg->user->member_group }}
                                                                            @endif
                                                                        </span>
                                                                    </div>
                                                                @endif
                                                            </div>
                                                        </div>

                                                        <!-- Kolom 3: Info Pendaftaran, Lampiran & Aksi Cepat -->
                                                        <div class="col-12 col-lg-4">
                                                            <div class="psb-detail-section-title">
                                                                <i class="fas fa-file-alt text-primary"></i>
                                                                Pendaftaran, Dokumen &amp; Kontak
                                                            </div>
                                                            <div class="psb-kv-list mb-3">
                                                                <div class="psb-kv-item">
                                                                    <span class="psb-kv-label">Unit &amp; Gelombang</span>
                                                                    <span class="psb-kv-value">{{ $schoolName }} ({{ $waveName }})</span>
                                                                </div>
                                                                <div class="psb-kv-item">
                                                                    <span class="psb-kv-label">Tahun Ajaran / Jalur</span>
                                                                    <span class="psb-kv-value">{{ $academicYearName }} &bull; {{ $reg->track->name ?? ucfirst(strtolower($trackType)) }}</span>
                                                                </div>
                                                            </div>

                                                            <div class="d-flex flex-wrap gap-2 mt-3">
                                                                @if ($kkUrl)
                                                                    <a href="{{ $kkUrl }}" target="_blank" rel="noopener"
                                                                        class="btn btn-sm btn-light-info">
                                                                        <i class="fas fa-id-card me-1"></i> Lihat KK
                                                                    </a>
                                                                @endif
                                                                @if ($akteUrl)
                                                                    <a href="{{ $akteUrl }}" target="_blank" rel="noopener"
                                                                        class="btn btn-sm btn-light-info">
                                                                        <i class="fas fa-file-pdf me-1"></i> Akta Kelahiran
                                                                    </a>
                                                                @endif
                                                                @if ($ktaUrl)
                                                                    <a href="{{ $ktaUrl }}" target="_blank" rel="noopener"
                                                                        class="btn btn-sm btn-light-primary">
                                                                        <i class="fas fa-address-card me-1"></i> Lihat KTA
                                                                    </a>
                                                                @endif
                                                                @if ($waPhone)
                                                                    <a href="https://wa.me/{{ $waPhone }}" target="_blank" rel="noopener"
                                                                        class="btn btn-sm btn-success">
                                                                        <i class="fab fa-whatsapp me-1"></i> Hubungi Wali
                                                                    </a>
                                                                @endif
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="5" class="text-center py-10">
                                                <div class="d-flex flex-column align-items-center">
                                                    <i class="fas fa-folder-open fs-2x text-muted mb-3"></i>
                                                    <span class="text-muted fw-semibold">Tidak ada data pendaftaran</span>
                                                    @if (request()->hasAny(['search', 'academic_year', 'school_id', 'school_level', 'track_type', 'status']))
                                                        <a href="{{ route('psb.index') }}"
                                                            class="btn btn-sm btn-light mt-3">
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
                            <div class="text-muted small">
                                Menampilkan {{ $registrations->firstItem() ?? 0 }} - {{ $registrations->lastItem() ?? 0 }}
                                dari {{ $registrations->total() }} data
                            </div>
                            <div>
                                {{ $registrations->withQueryString()->links() }}
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>
@endsection

@push('js')
    <script>
        // Initialize tooltips & expandable detail rows
        document.addEventListener('DOMContentLoaded', function() {
            var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
            tooltipTriggerList.map(function(tooltipTriggerEl) {
                return new bootstrap.Tooltip(tooltipTriggerEl);
            });

            function toggleDetailRow(row) {
                var targetId = row.getAttribute('data-target');
                if (!targetId) return;
                var detailRow = document.getElementById(targetId);
                if (!detailRow) return;

                var isOpening = detailRow.classList.contains('d-none');
                detailRow.classList.toggle('d-none', !isOpening);
                row.classList.toggle('is-expanded', isOpening);
                row.setAttribute('aria-expanded', isOpening ? 'true' : 'false');

                var btn = row.querySelector('.btn-expand-toggle');
                if (btn) {
                    btn.setAttribute('aria-expanded', isOpening ? 'true' : 'false');
                }
            }

            document.querySelectorAll('.psb-row').forEach(function(row) {
                row.addEventListener('click', function(e) {
                    if (e.target.closest('a')) return;
                    toggleDetailRow(row);
                });
            });
        });
    </script>
@endpush
