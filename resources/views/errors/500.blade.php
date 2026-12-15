@extends('errors.layout')
@section('code', '500')
@section('title', 'Unexpected System Error')
@section('message', 'Something went wrong while processing your request. The issue has been recorded in the system log. Please try again or contact your DOLE IT Administrator.')
@section('actions')
    <a href="{{ url('/') }}" class="btn btn-primary">Return to Dashboard</a>
    <a href="javascript:location.reload()" class="btn btn-secondary">Try Again</a>
@endsection
