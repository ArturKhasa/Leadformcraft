@props(['href', 'inverted' => false])

<a
    href="{{ $href }}"
    {{ $attributes->class([
        'inline-flex items-center gap-3 rounded-full px-6 py-3 text-[clamp(1.1rem,1rem+0.5vw,1.5rem)] font-semibold transition-colors',
        'bg-white text-brand-700 hover:bg-brand-50 focus-visible:outline-white' => $inverted,
        'bg-brand-600 text-white hover:bg-brand-700' => ! $inverted,
    ]) }}
>
    {{ $slot }}
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="size-6 shrink-0 motion-safe:animate-nudge" aria-hidden="true">
        <path d="M5 12h14M13 6l6 6-6 6" />
    </svg>
</a>
