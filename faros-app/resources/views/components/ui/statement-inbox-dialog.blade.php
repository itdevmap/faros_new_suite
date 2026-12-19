@props(['id', 'title', 'autoOpen' => false])

<dialog id="{{ $id }}" class="control-dialog statement-inbox-dialog" aria-labelledby="{{ $id }}-title"
    {{ $attributes }} @if($autoOpen) open data-inbox-auto-open @endif>
    <header class="statement-inbox-dialog-header">
        <h2 id="{{ $id }}-title">{{ $title }}</h2>
        <form method="dialog"><button type="submit" class="control-button" autofocus>Tutup</button></form>
    </header>
    <div class="statement-inbox-dialog-body">
        @if($autoOpen)
            @include('workspace.operations.statement-feedback')
        @endif
        {{ $slot }}
    </div>
</dialog>
