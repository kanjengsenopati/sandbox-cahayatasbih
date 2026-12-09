@extends('layouts.master', ['title' => 'Peserta PPDB'])
@section('content')
<div class="content d-flex flex-column flex-column-fluid" id="kt_content">
    <!--begin::Toolbar-->
    <div class="toolbar" id="kt_toolbar">
        <!--begin::Container-->
        <div id="kt_toolbar_container" class="container-fluid d-flex flex-stack">
            <!--begin::Page title-->
            <div data-kt-swapper="true" data-kt-swapper-mode="prepend"
                data-kt-swapper-parent="{default: '#kt_content_container', 'lg': '#kt_toolbar_container'}"
                class="page-title d-flex align-items-center flex-wrap me-3 mb-5 mb-lg-0">
                <!--begin::Title-->
                <h1 class="d-flex text-dark fw-bolder fs-3 align-items-center my-1">Peserta PPDB</h1>
                <!--end::Title-->
                <!--begin::Separator-->
                <span class="h-20px border-gray-300 border-start mx-4"></span>
                <!--end::Separator-->
                <!--begin::Breadcrumb-->
                <ul class="breadcrumb breadcrumb-separatorless fw-bold fs-7 my-1">
                    <!--begin::Item-->
                    <li class="breadcrumb-item text-muted">
                        <a href="{{ route('ppdb.index') }}" class="text-muted text-hover-primary">Data PPDB</a>
                    </li>
                    <!--end::Item-->
                    <!--begin::Item-->
                    <li class="breadcrumb-item">
                        <span class="bullet bg-gray-300 w-5px h-2px"></span>
                    </li>
                    <!--end::Item-->
                    <!--begin::Item-->
                    <li class="breadcrumb-item text-dark">Peserta PPDB</li>
                    <!--end::Item-->
                </ul>
                <!--end::Breadcrumb-->
            </div>
            <!--end::Page title-->
            <!--begin::Actions-->

            <!--end::Actions-->
        </div>
        <!--end::Container-->
    </div>
    <!--end::Toolbar-->
    <!--begin::Post-->
    <div class="post d-flex flex-column-fluid">
        <!--begin::Container-->
        <div id="kt_content_container" class="container-xxl">
            <!--begin::Card-->

            <!--end::Card-->
            <!--begin::Modals-->

            <div class="card">
                <!--begin::Card header-->
                <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-3 border-0 pt-6">
                    <!--begin::Card title-->
                    <div class="card-title">
                        <h3 class="text-dark mb-0">Peserta PPDB {{ $ppdb->name ?? '' }}</h3>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-3">
                        <select id="filter-academic-year" class="form-select form-select-sm form-select-solid w-200px">
                            <option value="">Semua Tahun Ajaran</option>
                            @foreach ($academicYears ?? [] as $year)
                                <option value="{{ $year->id }}">{{ $year->name }}</option>
                            @endforeach
                        </select>
                        <a href="{{ route('psb.index') }}" class="btn btn-sm btn-light-primary">
                            <i class="fas fa-external-link-alt me-1"></i> Manajemen PSB
                        </a>
                    </div>
                    <!--end::Card title-->
                </div>
                <!--end::Card header-->
                <!--begin::Card body-->
                <div class="card-body pt-0">
                    <!--begin::Table-->
                    <div class="table-responsive">
                        <table id="table-ppdb" class="table align-middle table-row-dashed ">
                            <thead>
                                <tr class="text-start text-gray-400 fw-bolder fs-7 text-uppercase gs-0">
                                    <th style="width: 5%">No</th>
                                    <th>No Registrasi</th>
                                    <th>Nama Siswa</th>
                                    <th>Jenis Kelamin</th>
                                    <th>Asal Sekolah</th>
                                    <th>Tahun Ajaran</th>
                                    <th>Jalur</th>
                                    <th>Status</th>
                                    <th class="text-center min-w-100px" style="width: 15%">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="text-gray-600 fw-bold"></tbody>
                        </table>
                    </div>
                    <!--end::Table-->
                </div>
                <!--end::Card body-->
            </div>

        </div>
        <!--end::Container-->
    </div>
    <!--end::Post-->
</div>
@endsection
@push('js')
<script>
    $(document).ready(() => {
        var tablePPdbType = $('#table-ppdb').DataTable({
            ordering: false,
            processing: true,
            serverSide: true,
            ajax: {
                url: "{{ route('ppdb.show', $ppdb->id) }}",
                data: function(d) {
                    d.academic_year_id = $('#filter-academic-year').val();
                }
            },
            language: {
                "paginate": {
                    "next": "<i class='fa fa-angle-right'></i>",
                    "previous": "<i class='fa fa-angle-left'></i>"
                },
                "loadingRecords": "Loading...",
                "processing": "Processing...",
            },
            columns: [{
                    "data": null,
                    "sortable": false,
                    "searchable": false,
                    render: function(data, type, row, meta) {
                        return meta.row + meta.settings._iDisplayStart + 1;
                    }
                },
                {
                    data: 'no_reg',
                    name: 'no_reg'
                },
                {
                    data: 'student_name',
                    name: 'student_name'
                },
                {
                    data: 'gender',
                    name: 'gender',
                    searchable: false
                },
                {
                    data: 'origin_school',
                    name: 'origin_school'
                },
                {
                    data: 'academic_year',
                    name: 'academic_year',
                    searchable: false
                },
                {
                    data: 'track_name',
                    name: 'track_name',
                    searchable: false
                },
                {
                    data: 'translated_status',
                    name: 'translated_status',
                    searchable: false
                },
                {
                    data: 'action',
                    name: 'action',
                    orderable: false,
                    searchable: false
                },
            ]
        });

        $('#filter-academic-year').on('change', function() {
            tablePPdbType.ajax.reload();
        });
    });
</script>
@endpush