@extends('aftersales.dealer.layouts.app')

@section('title', 'Home - After Sales Dealer')

@section('navtop')
    {{ view('aftersales.dealer.layouts.navtop') }}
@endsection

@section('sidebar')
    {{ view('aftersales.dealer.layouts.sidebar') }}
@endsection

@section('content')
    <div class="content afsel-ui">
        {{-- $MenuDealer diisi view composer (menu RBAC Dealer sesuai role aktif) --}}
        @include('aftersales.components.home', [
            'portal' => 'Dealer',
            'menus'  => $MenuDealer ?? collect(),
            'can'    => $can,
            'stats'  => $stats,
            'sync'   => [],
        ])
    </div>
@endsection
