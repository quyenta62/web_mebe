@extends('layouts.app')

@section('title', 'Thêm group')

@section('content')
<div class="stack narrow">
    <h1>Thêm group</h1>
    <form method="POST" action="{{ route('groups.store') }}" class="panel stack">
        @include('groups._form')
    </form>
</div>
@endsection
