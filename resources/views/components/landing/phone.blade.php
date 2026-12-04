@props(['label'])

{{-- Макет телефона: внутри — упрощённый экран продукта, для скринридеров это одна картинка с подписью --}}
<div role="img" aria-label="{{ $label }}" class="w-[17.5rem] shrink-0 overflow-hidden rounded-[2.75rem] border-[0.6rem] border-neutral-900 bg-white shadow-2xl shadow-brand-900/20">
    <div aria-hidden="true" class="flex min-h-[29rem] flex-col text-left text-neutral-900">
        <div class="flex items-center justify-between px-6 pt-3 pb-2 text-xs font-semibold">
            <span>12:48</span>
            <span class="h-5 w-20 rounded-full bg-neutral-900"></span>
            <span class="flex items-center gap-1">
                <span class="h-2.5 w-4 rounded-sm bg-neutral-900"></span>
                <span class="h-2.5 w-5 rounded-sm border border-neutral-900"></span>
            </span>
        </div>
        <div class="flex min-h-0 grow flex-col">{{ $slot }}</div>
    </div>
</div>
