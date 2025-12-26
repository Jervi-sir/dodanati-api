{{-- resources/views/home.blade.php --}}
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Dodanati — Know the Road Before You Drive</title>
  <meta name="description" content="Dodanati is a map app that helps you spot speed bumps and road holes, plan your trip, and estimate how many bumps and holes are on the way." />
  <meta property="og:title" content="Dodanati — Road Bumps & Holes Map" />
  <meta property="og:description" content="Mark speed bumps and road holes, see them on the map, and estimate your trip comfort before you go." />
  <meta property="og:type" content="website" />
  <meta name="theme-color" content="#000000" />

  <!-- Tailwind CDN -->
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = {
      theme: {
        extend: {
          colors: {
            paper: '#050608',           // main background
            surface: '#0B0D11',         // cards / sections
            surfaceAlt: '#111827',      // alternate surface
            primary: {                  // simple dark button tone
              DEFAULT: '#111827',
              600: '#020617',
              700: '#020617',
            },
            ink: {                      // light text on dark
              DEFAULT: '#F9FAFB',
              600: '#E5E7EB',
              500: '#E5E7EB',
              300: '#9CA3AF',
              200: 'rgba(148,163,184,0.7)',
            },
            borderSubtle: 'rgba(148,163,184,0.35)',
          },
          boxShadow: {
            'e-1': '0 1px 2px rgba(0,0,0,0.35)',
            'e-2': '0 2px 6px rgba(0,0,0,0.45)',
            'e-3': '0 4px 12px rgba(0,0,0,0.55)',
            'e-4': '0 8px 20px rgba(0,0,0,0.65)',
          },
          borderRadius: {
            xl: '24px',
          },
          fontWeight: {
            extrablack: '900',
          }
        }
      }
    }
  </script>
  <style>
    /* Smooth card hover */
    .card { transition: transform .2s ease, box-shadow .2s ease; }
    .card:hover { transform: translateY(-2px); box-shadow: 0 8px 24px rgba(0,0,0,0.7); }

    /* Subtle grid background */
    .bg-grid {
      background-image: radial-gradient(rgba(148,163,184,0.22) 1px, transparent 1px);
      background-size: 18px 18px;
    }
  </style>
</head>
<body class="bg-paper text-ink antialiased">

  <!-- Top Nav -->
  <header class="sticky top-0 z-30 bg-paper/90 backdrop-blur border-b border-borderSubtle">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
      <div class="flex items-center gap-3">
        <div class="h-9 w-9 rounded-lg bg-surfaceAlt grid place-items-center">
          <!-- Simple logo mark -->
          <img src="./logo.png" alt="Dodanati logo" class="h-6 w-6 object-contain" />
        </div>
        <span class="font-extrabold tracking-tight text-lg text-ink">Dodanati</span>
      </div>
      <nav class="hidden md:flex items-center gap-8 text-ink-300 text-sm">
        <a href="#features" class="hover:text-ink-500">Features</a>
        <a href="#how" class="hover:text-ink-500">How it works</a>
        <a href="#contribute" class="hover:text-ink-500">Contribute</a>
        <a href="#faq" class="hover:text-ink-500">FAQ</a>
      </nav>
      <div class="flex items-center gap-3">
        <a href="#download" class="hidden sm:inline-flex rounded-lg px-3 py-2 text-xs font-semibold bg-primary text-ink shadow-e-2 hover:bg-primary-600">
          Get the app
        </a>
      </div>
    </div>
  </header>

  <!-- Hero -->
  <section class="relative overflow-hidden">
    <div class="absolute inset-0 bg-gradient-to-b from-white/5 via-transparent to-transparent pointer-events-none"></div>
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 py-20">
      <div class="grid lg:grid-cols-2 gap-10 items-center">
        <div>
          <p class="inline-flex items-center text-[11px] font-semibold uppercase tracking-wider text-ink-300 bg-white/5 border border-borderSubtle rounded-full px-3 py-1">
            Android • iOS • Web
          </p>
          <h1 class="mt-4 text-[34px]/[40px] font-extrabold text-ink">
            See every speed bump and hole before you hit the road.
          </h1>
          <p class="mt-4 text-ink-300 max-w-xl text-sm sm:text-base">
            Dodanati is a simple dark map that highlights speed bumps and road holes, so you can plan smoother trips.
            Mark what you see, preview your route, and estimate how many bumps and holes are waiting ahead.
          </p>
          <div id="download" class="mt-8 flex flex-wrap items-center gap-3">
            <a href="#" class="rounded-xl bg-ink text-paper px-4 py-3 text-sm font-semibold shadow-e-2 hover:shadow-e-3">
              Download for Android
            </a>
            <a href="#" class="rounded-xl bg-surfaceAlt text-ink px-4 py-3 text-sm font-semibold shadow-e-2 border border-borderSubtle hover:bg-surface">
              Download for iOS
            </a>
            <a href="#" class="rounded-xl bg-surface px-4 py-3 text-sm font-semibold shadow-e-2 border border-borderSubtle hover:bg-surfaceAlt text-ink">
              Open Web App
            </a>
          </div>
          <p class="mt-3 text-[12px] text-ink-300">
            Free to use. Anonymous by default. Just open the map and see the road reality.
          </p>
        </div>

        <!-- Mock phone UI -->
        <div class="relative">
          <div class="relative mx-auto w-[320px] rounded-[32px] bg-surface shadow-e-4 border border-borderSubtle overflow-hidden card">
            <div class="h-10 bg-surfaceAlt text-ink grid place-items-center text-[11px] font-semibold tracking-wide border-b border-borderSubtle">
              Dodanati · Road bumps map
            </div>
            <div class="p-4 space-y-3 bg-grid">
              <img src="./app-phone.png" alt="Dodanati map mock" class="rounded-xl border border-borderSubtle" />

              {{-- Example UI blocks (optional, uncomment if you want more detail inside the mock) --}}
              {{--
              <div class="bg-surface rounded-xl p-3 border border-borderSubtle">
                <div class="flex justify-between items-center">
                  <div>
                    <p class="text-xs font-semibold text-ink">Route preview</p>
                    <p class="text-[11px] text-ink-300">
                      7.3 km • 14 speed bumps • 3 holes
                    </p>
                  </div>
                  <span class="text-[11px] bg-white/5 text-ink px-2 py-1 rounded-lg border border-borderSubtle">
                    18 min
                  </span>
                </div>
              </div>

              <div class="bg-surface rounded-xl p-3 border border-borderSubtle">
                <div class="flex justify-between items-center">
                  <div>
                    <p class="text-xs font-semibold text-ink">Nearby segment</p>
                    <p class="text-[11px] text-ink-300">
                      3 bumps • 1 hole in the next 500 m
                    </p>
                  </div>
                  <span class="text-[11px] bg-white/5 text-ink px-2 py-1 rounded-lg border border-borderSubtle">
                    Ahead
                  </span>
                </div>
              </div>
              --}}
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- Value props -->
  <section id="features" class="py-16 bg-surface">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
      <div class="grid md:grid-cols-3 gap-6">
        <div class="card rounded-xl p-6 border border-borderSubtle bg-surfaceAlt shadow-e-1">
          <div class="h-10 w-10 rounded-xl bg-white/5 grid place-items-center mb-4 border border-borderSubtle">
            <!-- radar / map icon -->
            <svg class="h-5 w-5 text-ink" viewBox="0 0 24 24" fill="none">
              <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="1.5" />
              <path d="M12 3v9l5 5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />
            </svg>
          </div>
          <h3 class="font-bold text-ink text-sm sm:text-base">See bumps & holes on the map</h3>
          <p class="mt-2 text-ink-300 text-sm">
            Every marker is a speed bump or road hole shared by drivers like you. Zoom in, move the map, and explore the road surface in seconds.
          </p>
        </div>

        <div class="card rounded-xl p-6 border border-borderSubtle bg-surfaceAlt shadow-e-1">
          <div class="h-10 w-10 rounded-xl bg-white/5 grid place-items-center mb-4 border border-borderSubtle">
            <!-- route icon -->
            <svg class="h-5 w-5 text-ink" viewBox="0 0 24 24" fill="none">
              <path d="M6 4h2a3 3 0 0 1 0 6H7a3 3 0 0 0 0 6h11" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />
              <circle cx="6" cy="4" r="1.5" fill="currentColor" />
              <circle cx="18" cy="20" r="1.5" fill="currentColor" />
            </svg>
          </div>
          <h3 class="font-bold text-ink text-sm sm:text-base">Trip estimates that feel real</h3>
          <p class="mt-2 text-ink-300 text-sm">
            Choose a destination and see how many bumps and holes are expected along the way, so you can decide which route is worth it.
          </p>
        </div>

        <div class="card rounded-xl p-6 border border-borderSubtle bg-surfaceAlt shadow-e-1">
          <div class="h-10 w-10 rounded-xl bg-white/5 grid place-items-center mb-4 border border-borderSubtle">
            <!-- community / plus icon -->
            <svg class="h-5 w-5 text-ink" viewBox="0 0 24 24" fill="none">
              <circle cx="12" cy="8" r="3" stroke="currentColor" stroke-width="1.5" />
              <path d="M5 20a7 7 0 0 1 14 0" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />
              <path d="M5 6h3M6.5 4.5v3" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />
            </svg>
          </div>
          <h3 class="font-bold text-ink text-sm sm:text-base">Simple, community-powered map</h3>
          <p class="mt-2 text-ink-300 text-sm">
            Adding a bump or hole is one tap. No complicated UI, just dark map, white markers, and honest road info from the people who drive it.
          </p>
        </div>
      </div>
    </div>
  </section>

  <!-- How it works -->
  <section id="how" class="py-16 bg-paper">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
      <div class="grid lg:grid-cols-3 gap-6">
        <div class="rounded-xl p-6 border border-borderSubtle bg-surfaceAlt">
          <span class="text-[11px] font-bold text-ink-300 uppercase tracking-wide">Step 1</span>
          <h4 class="mt-2 font-bold text-ink text-sm sm:text-base">Open Dodanati</h4>
          <p class="mt-2 text-ink-300 text-sm">
            Allow location or search by city. Start with your daily routes, work commute, or favorite shortcuts.
          </p>
        </div>
        <div class="rounded-xl p-6 border border-borderSubtle bg-surfaceAlt">
          <span class="text-[11px] font-bold text-ink-300 uppercase tracking-wide">Step 2</span>
          <h4 class="mt-2 font-bold text-ink text-sm sm:text-base">Mark what you see</h4>
          <p class="mt-2 text-ink-300 text-sm">
            Tap once to add a speed bump. Tap again for a hole. Keep it simple, accurate, and useful for everyone.
          </p>
        </div>
        <div class="rounded-xl p-6 border border-borderSubtle bg-surfaceAlt">
          <span class="text-[11px] font-bold text-ink-300 uppercase tracking-wide">Step 3</span>
          <h4 class="mt-2 font-bold text-ink text-sm sm:text-base">Plan your ride</h4>
          <p class="mt-2 text-ink-300 text-sm">
            Choose a destination, review the bump & hole count, and take the route that fits your car, your time, and your patience.
          </p>
        </div>
      </div>
    </div>
  </section>

  <!-- Contribute CTA -->
  <section id="contribute" class="py-16 bg-surfaceAlt">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
      <div class="rounded-xl bg-surface border border-borderSubtle shadow-e-2 p-8 lg:flex items-center justify-between gap-6">
        <div>
          <h3 class="text-2xl font-extrabold text-ink">
            Help map every bump and hole in your city.
          </h3>
          <p class="mt-2 text-ink-300 text-sm">
            Dodanati only works if drivers contribute. Add the bumps you cross, the holes you avoid, and update segments as roads change.
          </p>
        </div>
        <a href="#" class="mt-6 lg:mt-0 inline-flex items-center justify-center rounded-xl bg-primary px-5 py-3 text-ink font-semibold text-sm shadow-e-2 hover:bg-primary-600 border border-borderSubtle">
          Start contributing
        </a>
      </div>
    </div>
  </section>

  <!-- FAQ -->
  <section id="faq" class="py-16 bg-paper">
    <div class="mx-auto max-w-4xl px-4 sm:px-6 lg:px-8">
      <h3 class="text-2xl font-extrabold text-ink text-center">
        Frequently asked questions
      </h3>
      <div class="mt-8 space-y-4">
        <details class="rounded-xl bg-surface border border-borderSubtle p-4 shadow-e-1">
          <summary class="font-semibold cursor-pointer text-sm text-ink">
            In which areas is Dodanati available?
          </summary>
          <p class="mt-2 text-ink-300 text-sm">
            Dodanati is starting with Algeria and grows where drivers contribute data. Even if your city is empty now, you can be the first to map it.
          </p>
        </details>

        <details class="rounded-xl bg-surface border border-borderSubtle p-4 shadow-e-1">
          <summary class="font-semibold cursor-pointer text-sm text-ink">
            Do I need an account to mark bumps and holes?
          </summary>
          <p class="mt-2 text-ink-300 text-sm">
            Basic browsing and previewing routes are available without sign-up. Creating an account unlocks history, favorites, and more advanced tools.
          </p>
        </details>

        <details class="rounded-xl bg-surface border border-borderSubtle p-4 shadow-e-1">
          <summary class="font-semibold cursor-pointer text-sm text-ink">
            How accurate are the counts for a trip?
          </summary>
          <p class="mt-2 text-ink-300 text-sm">
            Counts are based on community markers along your route. Roads change, so we encourage drivers to update segments when bumps are removed or new holes appear.
          </p>
        </details>

        <details class="rounded-xl bg-surface border border-borderSubtle p-4 shadow-e-1">
          <summary class="font-semibold cursor-pointer text-sm text-ink">
            Is Dodanati only for cars?
          </summary>
          <p class="mt-2 text-ink-300 text-sm">
            No. It’s useful for cars, motorcycles, delivery scooters, and even cyclists—anyone who cares about the quality of the road.
          </p>
        </details>
      </div>
    </div>
  </section>

  <!-- Footer -->
  <footer class="border-t border-borderSubtle bg-surface">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 py-10">
      <div class="flex flex-col md:flex-row items-center md:items-start justify-between gap-6">
        <div class="flex items-center gap-3">
          <div class="h-9 w-9 rounded-lg bg-surfaceAlt grid place-items-center border border-borderSubtle">
            <!-- Simple logo mark -->
            <img src="./logo.png" alt="Dodanati logo" class="h-6 w-6 object-contain" />
          </div>
          <span class="font-extrabold text-ink">Dodanati</span>
        </div>
        <div class="text-sm text-ink-300">
          <a href="{{ route('privacy') ?? '#' }}" class="hover:text-ink-500">Privacy</a>
        </div>
      </div>
      <p class="mt-6 text-xs text-ink-200">
        &copy; {{ date('Y') }} Dodanati. All rights reserved.
      </p>
    </div>
  </footer>

</body>
</html>
