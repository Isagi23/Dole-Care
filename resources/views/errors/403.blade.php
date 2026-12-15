@extends('errors.layout')
@section('code', '403')
@section('title', 'Access Restricted')
@section('message', 'Your account role does not have permission to perform this action or view this page. Contact your DOLE System Administrator if you need additional access.')
@section('actions')
    <a href="{{ url('/') }}" class="btn btn-primary">Return to Dashboard</a>
    <a href="javascript:history.back()" class="btn btn-secondary">Go Back</a>
@endsection
