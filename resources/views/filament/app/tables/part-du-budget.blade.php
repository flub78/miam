@php($valeur = $part($getRecord()))
@if ($valeur !== null)
    <div class="h-2 overflow-hidden rounded-full bg-white/30" title="{{ $valeur }} % du budget du jour">
        <div class="h-full rounded-full bg-white" style="width: {{ $valeur }}%"></div>
        <span class="sr-only">{{ $valeur }} % du budget du jour</span>
    </div>
@endif
