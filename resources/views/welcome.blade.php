<!DOCTYPE html>
<html lang="fr">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ config('app.name', 'Miam...') }} — Suivez vos calories, atteignez vos objectifs</title>

        <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">

        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-miam-decor bg-fixed font-sans text-miam-encre antialiased">
        <div class="flex min-h-screen p-2 sm:p-5">
        <div class="mx-auto flex w-full max-w-6xl flex-col rounded-carte bg-miam-fond px-6 py-8 shadow-2xl">
            <header class="flex items-center justify-between">
                <a href="/" class="flex items-center gap-2.5">
                    <span class="inline-flex h-11 w-11 items-center justify-center rounded-2xl bg-white shadow-sm ring-1 ring-miam-accent/35">
                        <img src="{{ asset('images/logo-miam.svg') }}" class="h-9 w-9" alt="Logo {{ config('app.name', 'Miam...') }}">
                    </span>
                    <span class="font-display text-2xl font-bold text-miam-principale">{{ config('app.name', 'Miam...') }}</span>
                </a>

                <nav class="flex items-center gap-3 text-sm">
                    @auth
                        <a href="{{ url('/app') }}"
                           class="inline-flex items-center rounded-bouton bg-miam-teinte-1 px-4 py-2 font-medium text-white transition hover:brightness-110">
                            Tableau de bord
                        </a>
                    @else
                        @if (Route::has('login'))
                            <a href="{{ route('login') }}"
                               class="inline-flex items-center rounded-bouton border border-miam-principale bg-white px-4 py-2 font-medium text-miam-principale transition hover:bg-white/70">
                                Connexion
                            </a>
                        @endif
                        @if (Route::has('register'))
                            <a href="{{ route('register') }}"
                               class="inline-flex items-center rounded-bouton bg-miam-teinte-1 px-4 py-2 font-medium text-white transition hover:brightness-110">
                                Créer un compte
                            </a>
                        @endif
                    @endauth
                </nav>
            </header>

            <main class="flex flex-1 items-center py-12">
                <div class="grid w-full items-center gap-10 lg:grid-cols-2 lg:gap-16">
                    <div>
                        <h1 class="font-display text-5xl font-bold leading-tight text-miam-encre sm:text-6xl">
                            {{ config('app.name', 'Miam...') }}
                        </h1>
                        <p class="mt-4 max-w-md text-lg leading-relaxed text-miam-encre/80">
                            Suivez vos calories, atteignez vos objectifs. Le suivi du poids et de
                            l'alimentation, simple, sur ordinateur comme sur smartphone.
                        </p>

                        <div class="mt-8 flex flex-wrap items-center gap-4">
                            <a href="{{ route('laraskel.sante') }}"
                               class="inline-flex items-center justify-center rounded-bouton bg-miam-teinte-1 px-6 py-3 font-medium text-white shadow-sm transition hover:brightness-110">
                                Vérifier l'installation
                            </a>
                        </div>

                        <ul class="mt-10 flex flex-col gap-2.5 text-sm text-miam-encre/70">
                            @foreach (['Naturel, frais et rassurant', 'Équilibre et bien-être', 'Approche positive et motivante'] as $point)
                                <li class="flex items-center gap-2.5">
                                    <span class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-miam-accent-pale/60 text-miam-principale">
                                        <svg class="h-3 w-3" viewBox="0 0 12 12" fill="none">
                                            <path d="M2.5 6.5 5 9l4.5-5.5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                                        </svg>
                                    </span>
                                    {{ $point }}
                                </li>
                            @endforeach
                        </ul>
                    </div>

                    <div class="order-first lg:order-last">
                        <div class="overflow-hidden rounded-carte bg-white shadow-carte ring-1 ring-miam-accent/35">
                            <img src="{{ asset('images/hero-aliments-frais.png') }}"
                                 alt="Assiette d'aliments frais et sains"
                                 class="w-full object-cover">
                        </div>
                    </div>
                </div>
            </main>

            <footer class="border-t border-miam-accent/35 pt-6 text-center text-sm text-miam-encre/60">
                {{ config('app.name', 'Miam...') }} — suivi de poids &amp; de calories · propulsé par Laraskel
            </footer>
        </div>
        </div>
    </body>
</html>
