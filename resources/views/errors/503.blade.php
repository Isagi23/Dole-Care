@extends('errors.layout')
@section('code', '503')
@section('title', 'System Under Maintenance')
@section('message', 'DOLE-CARE is temporarily offline for scheduled maintenance or backup. Please check back in a few moments.')
@section('actions')
    <a href="javascript:location.reload()" class="btn btn-primary">Refresh Page</a>
@endsection
