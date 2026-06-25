@props([
    'hasPassword' => false,
])

<span
    {{ $attributes->class(['admin-masked-password']) }}
    aria-label="{{ $hasPassword ? 'Password is set. Value hidden from administrators.' : 'No password set' }}"
>
    @if ($hasPassword)
        <span class="admin-masked-password__dots" aria-hidden="true">••••••••</span>
        <span class="admin-masked-password__hint">Hidden from admins</span>
    @else
        <span class="admin-masked-password__empty" aria-hidden="true">—</span>
    @endif
</span>
