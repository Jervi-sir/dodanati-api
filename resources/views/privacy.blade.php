{{-- resources/views/privacy.blade.php --}}
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Dodanati — Privacy Policy</title>
  <meta name="description" content="Privacy Policy for the Dodanati app, explaining how we collect and protect your data." />
  <meta name="theme-color" content="#000000" />

  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = {
      theme: {
        extend: {
          colors: {
            paper: '#050608',
            surface: '#0B0D11',
            surfaceAlt: '#111827',
            ink: {
              DEFAULT: '#F9FAFB',
              300: '#9CA3AF',
              200: 'rgba(148,163,184,0.7)',
            },
            borderSubtle: 'rgba(148,163,184,0.35)',
          }
        }
      }
    }
  </script>
</head>

<body class="bg-paper text-ink antialiased">

  <!-- HEADER -->
  <header class="sticky top-0 z-30 bg-paper/90 backdrop-blur border-b border-borderSubtle">
    <div class="mx-auto max-w-6xl px-4 h-16 flex items-center justify-between">
      <div class="flex items-center gap-3">
        <div class="h-9 w-9 rounded-lg bg-surfaceAlt grid place-items-center border border-borderSubtle">
          <img src="./logo.png" class="h-6 w-6 object-contain" />
        </div>
        <span class="font-extrabold tracking-tight text-lg">Dodanati</span>
      </div>

      <a href="/" class="text-ink-300 hover:text-ink">Home</a>
    </div>
  </header>

  <!-- MAIN CONTENT -->
  <main class="mx-auto max-w-3xl px-4 py-16">
    <h1 class="text-3xl font-extrabold text-ink text-center">Privacy Policy</h1>
    <p class="mt-4 text-ink-300 text-center text-sm">
      Last updated: {{ date('F d, Y') }}
    </p>

    <div class="mt-10 space-y-8 text-sm leading-relaxed">

      <!-- Section -->
      <section>
        <h2 class="text-xl font-bold text-ink mb-2">1. Introduction</h2>
        <p class="text-ink-300">
          Dodanati ("we", "our", "us") is a community-driven map app that helps users identify
          speed bumps and road holes. This Privacy Policy explains what data we collect,
          how we use it, and how we protect it.
        </p>
      </section>

      <!-- Section -->
      <section>
        <h2 class="text-xl font-bold text-ink mb-2">2. Data We Collect</h2>
        <p class="text-ink-300">We collect the minimum necessary data to make Dodanati functional:</p>
        <ul class="list-disc ml-6 mt-3 text-ink-300 space-y-1">
          <li><span class="text-ink">Location (optional):</span> Only when using map features or marking bumps/holes.</li>
          <li><span class="text-ink">Device information:</span> Basic device metadata for performance and crash reports.</li>
          <li><span class="text-ink">User contributions:</span> Speed bump and hole markers you add to the map.</li>
          <li><span class="text-ink">Account data (optional):</span> If you create an account, we store your email and profile info.</li>
        </ul>
      </section>

      <!-- Section -->
      <section>
        <h2 class="text-xl font-bold text-ink mb-2">3. How We Use Your Data</h2>
        <p class="text-ink-300">We use your information strictly to improve the app experience:</p>
        <ul class="list-disc ml-6 mt-3 text-ink-300 space-y-1">
          <li>Show accurate nearby road obstacles</li>
          <li>Improve route calculations and bump/hole estimates</li>
          <li>Maintain data quality and prevent abuse</li>
          <li>Enhance app performance and stability</li>
        </ul>
      </section>

      <!-- Section -->
      <section>
        <h2 class="text-xl font-bold text-ink mb-2">4. Location Privacy</h2>
        <p class="text-ink-300">
          Your real-time location is <span class="text-ink font-semibold">never stored on our servers</span>.
          Location is only used locally on your device to display map features.
        </p>
      </section>

      <!-- Section -->
      <section>
        <h2 class="text-xl font-bold text-ink mb-2">5. Sharing & Third Parties</h2>
        <p class="text-ink-300">
          We do <span class="text-ink">not sell or share your data</span> with advertisers.
        </p>
        <p class="mt-3 text-ink-300">
          Dodanati may use trusted service providers for:
        </p>
        <ul class="list-disc ml-6 mt-3 text-ink-300 space-y-1">
          <li>Crash analytics</li>
          <li>Map tile rendering</li>
          <li>Authentication (if you create an account)</li>
        </ul>
        <p class="mt-3 text-ink-300">
          These providers follow strict data protection rules.
        </p>
      </section>

      <!-- Section -->
      <section>
        <h2 class="text-xl font-bold text-ink mb-2">6. Your Rights</h2>
        <p class="text-ink-300">Depending on your region, you may request to:</p>
        <ul class="list-disc ml-6 mt-3 text-ink-300 space-y-1">
          <li>Access your stored data</li>
          <li>Delete your account</li>
          <li>Remove contributions tied to your profile</li>
          <li>Export your account information</li>
        </ul>
        <p class="mt-3 text-ink-300">Contact us if you wish to exercise any of these rights.</p>
      </section>

      <!-- Section -->
      <section>
        <h2 class="text-xl font-bold text-ink mb-2">7. Data Security</h2>
        <p class="text-ink-300">
          We use encryption and industry-standard security practices to protect your information.
          However, no system is perfectly secure, and we encourage safe online habits.
        </p>
      </section>

      <!-- Section -->
      <section>
        <h2 class="text-xl font-bold text-ink mb-2">8. Changes to This Policy</h2>
        <p class="text-ink-300">
          We may update this Privacy Policy as Dodanati evolves. Any changes will be posted on this page.
        </p>
      </section>

      <!-- Section -->
      <section>
        <h2 class="text-xl font-bold text-ink mb-2">9. Contact Us</h2>
        <p class="text-ink-300">
          If you have questions about privacy or data use, contact us at:
        </p>
        <p class="mt-2 text-ink font-semibold">support@dodanati.com</p>
      </section>

    </div>
  </main>

  <!-- FOOTER -->
  <footer class="border-t border-borderSubtle bg-surface mt-20">
    <div class="mx-auto max-w-6xl px-4 py-10 flex items-center justify-between">
      <span class="text-sm text-ink-300">&copy; {{ date('Y') }} Dodanati. All rights reserved.</span>
      <a href="/" class="text-sm text-ink-300 hover:text-ink">Back to home</a>
    </div>
  </footer>

</body>
</html>
