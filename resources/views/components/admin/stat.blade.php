@props(['label', 'value', 'hint' => null])

<div {{ $attributes->class('rounded-xl border border-neutral-200 p-4 dark:border-neutral-700') }}>
    <flux:text class="text-sm">{{ $label }}</flux:text>
    <div class="mt-1 text-2xl font-semibold text-zinc-900 dark:text-white">{{ $value }}</div>

    @if ($hint)
        <flux:text class="mt-1 text-xs">{{ $hint }}</flux:text>
    @endif
</div>
