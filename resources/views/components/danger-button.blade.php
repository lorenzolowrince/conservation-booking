<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex items-center justify-center gap-2 px-6 py-3 rounded-full font-semibold text-[0.95rem] leading-tight bg-red-700 text-white shadow-sm hover:bg-red-800 active:scale-[0.98] transition']) }}>
    {{ $slot }}
</button>
