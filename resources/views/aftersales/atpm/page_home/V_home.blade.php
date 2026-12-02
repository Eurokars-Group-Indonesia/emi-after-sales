@extends('aftersales.atpm.layouts.app')

@section('title', 'Home - After Sales ATPM')

@section('navtop')
    {{ view('aftersales.atpm.layouts.navtop') }}
@endsection

@section('sidebar')
    {{ view('aftersales.atpm.layouts.sidebar') }}
@endsection

@section('content')
    <div class="content afsel-ui">
        {{-- $MenuAtpmAfterSales diisi view composer (menu RBAC ATPM sesuai role aktif) --}}
        @include('aftersales.components.home', [
            'portal' => 'ATPM',
            'menus'  => $MenuAtpmAfterSales ?? collect(),
            'can'    => $can,
            'stats'  => $stats,
            'sync'   => $sync,
        ])
    </div>
@endsection
