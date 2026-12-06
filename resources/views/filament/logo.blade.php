{{-- Logo du panel /app : image de la charte suivie du nom de l'application. --}}
<span class="inline-flex h-full items-center gap-2">
    <img src="{{ asset('images/logo-miam.svg') }}" alt="" class="h-full w-auto">
    <span>{{ config('app.name', 'Miam...') }}</span>
</span>
