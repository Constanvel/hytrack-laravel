/**
 * Splash saat aplikasi pertama dimuat (resources/views/partials/splash.blade.php). Loader-nya hanya
 * maju pada tahap nyata (tergambar bersama HTML, bundle ini berjalan, halaman pertama dirender), dan
 * animasi keluar dimulai begitu aplikasi siap, dari posisi intro mana pun: tidak ada waktu minimum.
 */
const find = () => document.getElementById('splash');

// Tahap kedua: bundle aplikasi sudah berjalan.
find()?.style.setProperty('--p', '0.6');

const ease = 'cubic-bezier(0.65, 0, 0.35, 1)';
// Tepi kiri pita yang miring, sama seperti di CSS: 300 dari 916 di frame Figma.
const edge = (x: string) => `polygon(${x} 0, 100% 0, 100% 100%, calc(${x} + 32.75vh) 100%)`;

export function hideSplash() {
  const splash = find();
  if (!splash) return;
  // Tab di latar belakang menghentikan frame animasi, dan memang tidak ada yang melihat splash di sana.
  if (document.hidden) return splash.remove();
  splash.style.setProperty('--p', '1');
  // Dua frame, agar halaman pertama sudah tergambar di bawahnya sebelum splash hilang.
  requestAnimationFrame(() =>
    requestAnimationFrame(() =>
      matchMedia('(prefers-reduced-motion: reduce)').matches ? splash.remove() : leave(splash),
    ),
  );
}

function leave(splash: HTMLElement) {
  const part = (selector: string) => splash.querySelector<HTMLElement>(selector)!;
  // Nilai awal implisit: setiap bagian berangkat dari posisi intro-nya saat itu.
  for (const selector of ['.splash-name', '.splash-tagline', '.splash-load']) {
    part(selector).animate({ opacity: 0 }, { duration: 220, easing: 'ease-out', fill: 'forwards' });
  }
  // Logo berhenti di tengah, lebih besar, saat pita teal mencapainya (Figma 43:218).
  const lockup = part('.splash-lockup');
  const shift = getComputedStyle(lockup).getPropertyValue('--shift');
  part('.splash-mark').animate(
    { transform: `translateX(${shift}) scale(1.46)` },
    { duration: 420, easing: ease, fill: 'forwards' },
  );
  // Pita melintasi layar dan tepi belakangnya membuka halaman: splash dipotong di sepanjang garis
  // miring yang sama, dengan waktu yang sama.
  const from = '-104.8vh';
  const to = '100vw';
  const timing: KeyframeAnimationOptions = {
    duration: 600,
    delay: 100,
    easing: ease,
    fill: 'forwards',
  };
  part('.splash-sweep-out').animate(
    { transform: [`translateX(${from})`, `translateX(${to})`] },
    timing,
  );
  const remove = () => splash.remove();
  splash.animate({ clipPath: [edge(from), edge(to)] }, timing).finished.then(remove, remove);
  setTimeout(remove, 1500);
}
