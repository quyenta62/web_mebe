@extends('layouts.app')

@section('title', 'Sửa món cần săn')

@section('content')
<form method="POST" action="{{ route('watches.update', $watch) }}" class="card card-body mx-auto" style="max-width: 860px">
    @csrf @method('PUT')
    <h1 class="h4">Sửa: {{ $watch->name }}</h1>
    @include('watches._form')
    <div class="mt-3 d-flex gap-2">
        <button class="btn btn-primary">Lưu</button>
        <a href="{{ route('watches.index') }}" class="btn btn-outline-secondary">Huỷ</a>
    </div>
</form>
@endsection
