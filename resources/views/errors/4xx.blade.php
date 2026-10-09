{{-- Estado sin vista propia cuando la página de error Inertia no se puede armar (App\Support\TextosError). --}}
@php($textos = \App\Support\TextosError::de($exception->getStatusCode()))

@extends('errors::minimal')

@section('title', $textos['titulo'])
@section('code', $exception->getStatusCode())
@section('message', $textos['descripcion'])
