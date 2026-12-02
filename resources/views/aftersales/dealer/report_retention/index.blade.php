@extends('aftersales.dealer.layouts.app')

{{--
    Retention Report Dealer: hanya data dealer user yang login (filter dealer ditentukan server).
    Isi halaman: aftersales.components.report-retention (sama dengan Retention Report ATPM).
--}}

@section('title', $pageTitle)

@section('navtop')
    {{ view('aftersales.dealer.layouts.navtop') }}
@endsection

@section('sidebar')
    {{ view('aftersales.dealer.layouts.sidebar') }}
@endsection

@section('content')
    {{-- Tombol Copy / Excel di popup detail: layout Dealer memakai DataTables 2.x tanpa plugin Buttons
         (layout ATPM sudah memuat Buttons versi 1.x lokal) → muat Buttons 3.x + JSZip yang cocok dengan DataTables 2.x --}}
    <link href="https://cdn.datatables.net/buttons/3.2.4/css/buttons.dataTables.min.css" rel="stylesheet">
    <script src="https://cdn.datatables.net/buttons/3.2.4/js/dataTables.buttons.min.js"></script>
    <script src="{{ asset('assets/vendor/datatable/jszip.min.js') }}"></script>
    <script src="https://cdn.datatables.net/buttons/3.2.4/js/buttons.html5.min.js"></script>

    @include('aftersales.components.report-retention', [
        'homeUrl'    => route('aftersales.dealer.home'),
        'dataDealer' => null,
        'dealerName' => $dealerName,
    ])
@endsection
