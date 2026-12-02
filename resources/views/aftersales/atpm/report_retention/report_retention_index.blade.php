@extends('aftersales.atpm.layouts.app')

{{--
    Retention Report & Retention Report Old ATPM (view yang sama, beda judul & endpoint retrieve).
    Isi halaman: aftersales.components.report-retention (dipakai juga Retention Report Dealer).
--}}

@section('title', $pageTitle)

@section('navtop')
    {{ view('aftersales.atpm.layouts.navtop') }}
@endsection

@section('sidebar')
    {{ view('aftersales.atpm.layouts.sidebar') }}
@endsection

@section('content')
    @include('aftersales.components.report-retention', [
        'homeUrl' => route('aftersales.atpm.home'),
    ])
@endsection
