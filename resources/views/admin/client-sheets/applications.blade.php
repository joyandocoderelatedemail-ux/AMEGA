@extends('layouts.immigration')

@section('title', $service['label'].' - AMEGA Admin')

{{-- A service's transactions (the shared desk list): held files first, then in progress, then released. --}}
@section('content')
    {{-- A retired service lists its old files but starts no new one. --}}
    @include('partials._service-list', [
        'label' => $service['label'],
        'icon' => $service['icon'],
        'blurb' => $service['blurb'],
        'newUrl' => $service['startable'] ? route('admin.client-sheets.start', ['service' => $service['key']]) : null,
        'rows' => $rows,
        'hidden' => ['service' => $service['key']],
    ])
@endsection
