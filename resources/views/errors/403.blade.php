@extends('errors.layout')
@section('code', '403')
@section('title', 'Acceso exclusivo para Master')
@section('message', 'Su cuenta inició sesión correctamente, pero no tiene autorización para entrar a esta sección.')
@section('detail')
    El área global solamente puede utilizarse con una cuenta Master autorizada. Si inició sesión con una cuenta de empresa, cierre la sesión y use el acceso correspondiente.
@endsection
