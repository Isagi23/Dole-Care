@extends('errors.layout')
@section('code', '404')
@section('title', 'Page Not Found')
@section('message', 'The record or page you are looking for does not exist, may have been archived, or was moved.')
@section('actions')
    <a href="{{ url('/') }}" class="btn btn-primary">Return to Dashboard</a>
    <a href="javascript:history.back()" class="btn btn-secondary">Go Back</a>
@endsection
