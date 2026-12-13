@extends('layouts.panel', ['role' => 'store'])
@section('title', 'My Profile')
@section('heading', 'My Profile')

@section('content')
    @include('partials.profile', ['role' => 'store'])
@endsection