@extends('errors.layout')
@section('code', '429')
@section('title', 'Too Many Requests')
@section('message', 'You have made too many attempts in a short time. Please wait a minute before trying again.')
@section('actions')
    <a href="{{ url('/login') }}" class="btn btn-primary">Back to Sign In</a>
@endsection
