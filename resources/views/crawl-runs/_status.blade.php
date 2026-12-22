@php
    [$class, $label] = match ($run->status) {
        \App\Enums\CrawlRunStatus::Pending => ['badge-busy', 'Pending'],
        \App\Enums\CrawlRunStatus::Running => ['badge-busy', 'Running'],
        \App\Enums\CrawlRunStatus::Success => ['badge-ok', 'Success'],
        \App\Enums\CrawlRunStatus::Failed => ['badge-bad', 'Failed'],
    };
@endphp
<span class="badge {{ $class }}">{{ $label }}</span>
