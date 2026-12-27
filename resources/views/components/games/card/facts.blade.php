@props(['items' => []])

{{-- Label / value rows; an empty value shows as a dash. --}}
<dl {{ $attributes->merge(['class' => '-mx-4 -mb-4']) }}>
    @foreach ($items as $label => $value)
    <div class="flex min-h-11 items-center justify-between gap-3 border-t border-divider px-4 py-2">
        <dt class="shrink-0 text-[14px] text-muted">{{ $label }}</dt>
        <dd @class(['min-w-0 text-right text-[14px] font-medium', 'text-ink' => $value !== '', 'text-faint' => $value === ''])>{{ $value !== '' ? $value : '—' }}</dd>
    </div>
    @endforeach
</dl>
