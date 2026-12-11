<button {{ $attributes->merge(['type' => 'button', 'class' => 'btn-secondary justify-center']) }}>
    {{ $slot }}
</button>
