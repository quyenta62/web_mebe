@extends('layouts.app')

@section('title', 'Sửa món cần săn')

@section('content')
<div class="stack narrow">
    <h1>Sửa: {{ $watch->name }}</h1>
    <form method="POST" action="{{ route('watches.update', $watch) }}" class="panel stack">
        @csrf @method('PUT')
        @include('watches._form')
        <div class="row">
            <button class="btn btn-primary">Lưu</button>
            <a href="{{ route('watches.index') }}" class="btn">Huỷ</a>
        </div>
    </form>
</div>
@endsection
