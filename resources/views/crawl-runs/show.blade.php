@extends('layouts.app')

@section('title', 'Crawl run #'.$run->id)

@section('content')
<div class="stack narrow">
<a href="{{ route('crawl-runs.index') }}" class="small">&larr; Crawl Runs</a>
<h1>Crawl run #{{ $run->id }} @include('crawl-runs._status', ['run' => $run])</h1>

<div class="panel">
        <dl class="facts">
            <dt>Group</dt>
            <dd>
                {{ $run->group?->name ?? '—' }}
                <code>{{ $run->group?->facebook_group_id }}</code>
                @if ($run->group?->trashed())
                    <span class="badge">đã xoá</span>
                @elseif ($run->group)
                    · <a href="{{ route('posts.index', ['group' => $run->group->id]) }}">Xem bài của group</a>
                @endif
            </dd>

            <dt>Số bài yêu cầu</dt>
            <dd>{{ $run->max_posts ?? 'mặc định ('.config('crawler.max_posts').')' }}</dd>

            <dt>Posts found</dt>
            <dd>{{ number_format($run->posts_found) }}</dd>

            <dt>Posts created</dt>
            <dd>{{ number_format($run->posts_created) }}</dd>

            <dt>Tạo lúc</dt>
            <dd>{{ \App\Support\DisplayTime::format($run->created_at) }}</dd>

            <dt>Started</dt>
            <dd>{{ \App\Support\DisplayTime::format($run->started_at) }}</dd>

            <dt>Finished</dt>
            <dd>{{ \App\Support\DisplayTime::format($run->finished_at) }}</dd>

            <dt>Thời gian chạy</dt>
            <dd>{{ $run->durationSeconds() === null ? '—' : $run->durationSeconds().' giây' }}</dd>
        </dl>
</div>

@if ($run->error_message)
    <section class="panel stack" role="alert">
        <h2>Lỗi @if ($run->errorCode())<code>{{ $run->errorCode() }}</code>@endif</h2>
        <pre>{{ $run->error_message }}</pre>
    </section>
@endif
</div>
@endsection
