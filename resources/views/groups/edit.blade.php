@extends('layouts.app')

@section('title', 'Sửa group')

@section('content')
<div class="stack narrow">
    <h1>Sửa group</h1>
    <form method="POST" action="{{ route('groups.update', $group) }}" class="panel stack">
        @method('PUT')
        @include('groups._form')
    </form>
</div>
@endsection
