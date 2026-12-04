@props(['title', 'picture' => null])

<section class="flex flex-col items-center gap-10 rounded-3xl bg-white px-5 py-10 sm:px-10 md:flex-row md:gap-16 md:px-16 md:py-16">
    <div class="min-w-0 grow">
        <h2 class="text-[clamp(1.75rem,1.5rem+1vw,2.25rem)] leading-tight font-semibold tracking-tight text-balance text-neutral-950">{{ $title }}</h2>
        <div class="mt-4 flex max-w-2xl flex-col gap-4 text-[clamp(1rem,0.95rem+0.3vw,1.2rem)] leading-snug font-medium text-neutral-600">
            {{ $slot }}
        </div>
    </div>
    @if ($picture)
        {{ $picture }}
    @endif
</section>
