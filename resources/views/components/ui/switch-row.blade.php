@props(['label'])

{{--
    Switch card from the recipe-form mockup: white row, optional icon (phone
    only), label, 44×26 switch. No hint text. wire:model / x-model on the input.
--}}
<label class="flex min-h-[52px] cursor-pointer items-center gap-2.5 rounded-[14px] border border-line bg-surface px-3 py-2">
    @isset($icon)
    <span class="flex text-ink-soft lg:hidden">{{ $icon }}</span>
    @endisset
    <span class="flex-1 min-w-0 text-[15px] font-medium text-ink">{{ $label }}</span>
    <input type="checkbox" role="switch" {{ $attributes->merge(['class' => 'peer sr-only']) }} />
    <span class="relative h-[26px] w-11 shrink-0 rounded-full bg-[#CFC6B9] transition-colors peer-checked:bg-sage peer-focus-visible:ring-2 peer-focus-visible:ring-ink dark:bg-field after:absolute after:left-[3px] after:top-[3px] after:size-5 after:rounded-full after:bg-white after:shadow-[0_1px_2px_rgba(0,0,0,0.2)] after:transition-transform peer-checked:after:translate-x-[18px]"></span>
</label>
