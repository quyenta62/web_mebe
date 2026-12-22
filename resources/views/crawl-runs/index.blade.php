@extends('layouts.app')

@section('title', 'Crawl Runs')

@section('content')
<div class="head"><h1>Crawl Runs</h1></div>

@if ($runs->isEmpty())
    <div class="panel empty">Chưa có lần crawl nào.</div>
@else
        <table class="table">
            <thead>
            <tr>
                <th>#</th>
                <th>Group</th>
                <th>Started</th>
                <th>Finished</th>
                <th>Status</th>
                <th class="num">Posts found</th>
                <th class="num">Posts created</th>
                <th>Error</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($runs as $run)
                <tr>
                    <td data-label="Crawl run"><a href="{{ route('crawl-runs.show', $run) }}">#{{ $run->id }}</a></td>
                    <td data-label="Group">
                        <span>
                            {{ $run->group?->name ?? $run->group?->facebook_group_id ?? '—' }}
                            @if ($run->group?->trashed())<span class="badge">đã xoá</span>@endif
                        </span>
                    </td>
                    <td data-label="Started">{{ \App\Support\DisplayTime::format($run->started_at) }}</td>
                    <td data-label="Finished">{{ \App\Support\DisplayTime::format($run->finished_at) }}</td>
                    <td data-label="Status">@include('crawl-runs._status', ['run' => $run])</td>
                    <td data-label="Posts found" class="num">
                        <span>{{ number_format($run->posts_found) }}@if ($run->max_posts)<span class="muted">/{{ $run->max_posts }}</span>@endif</span>
                    </td>
                    <td data-label="Posts created" class="num">{{ number_format($run->posts_created) }}</td>
                    <td data-label="Error" style="max-width: 22rem; overflow-wrap: anywhere">
                        @if ($run->error_message)
                            <a href="{{ route('crawl-runs.show', $run) }}" class="error" title="Xem chi tiết lỗi">
                                {{ \Illuminate\Support\Str::limit($run->error_message, 120) }}
                            </a>
                        @else
                            <span class="muted">—</span>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>

    <div class="count" style="margin-top: 1rem">
        <span class="muted small">
            Hiển thị {{ $runs->firstItem() }}–{{ $runs->lastItem() }} / {{ number_format($runs->total()) }} crawl runs
        </span>
        {{ $runs->onEachSide(1)->links('partials.pagination') }}
    </div>
@endif
@endsection
