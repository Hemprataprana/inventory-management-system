@extends('layouts.panel', ['role' => 'admin'])
@section('title', 'My Profile')
@section('heading', 'My Profile')

@section('content')
    @include('partials.profile', ['role' => 'admin'])
@endsection