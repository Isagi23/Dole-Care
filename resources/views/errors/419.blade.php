@extends('errors.layout')
@section('code', '419')
@section('title', 'Session Expired')
@section('message', 'Your security session timed out while the page was idle. Please refresh the page or sign in again to continue safely.')
@section('actions')
    <a href="{{ url('/login') }}" class="btn btn-primary">Sign In Again</a>
    <a href="javascript:location.reload()" class="btn btn-secondary">Refresh Page</a>
@endsection
