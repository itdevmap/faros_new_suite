@props(['code' => null, 'sourceId' => null, 'snapshotId' => null])
{{ app(\App\Support\GlAccountLabel::class)->label(auth()->user(), $code, $sourceId ? (int) $sourceId : null, $snapshotId) }}
