import { Link, usePage } from '@inertiajs/react';
import { Icon, Avatar, Notice } from './ui';
import { useEffect, type ReactNode } from 'react';
import { GuideHint, useGuide, type GuideStep } from '@/features/guide/guide';

export function Shell({
  title,
  subtitle,
  back,
  children,
  hya = false,
  queue = false,
  bare = false,
  nav = false,
  guide,
  decor,
  brand = false,
  action,
  className = '',
}: {
  title: string;
  subtitle?: string;
  back?: string;
  children: ReactNode;
  hya?: boolean;
  queue?: boolean;
  /** Tanpa navigasi, lonceng, atau Hya: untuk layar login dan tautan pendamping publik. */
  bare?: boolean;
  /** Tetap menampilkan navigasi bawah di halaman polos (Figma 43:2 Riwayat kunjungan). */
  nav?: boolean;
  guide?: GuideStep;
  /** Aksen latar dari desain: gelombang mint di atas navigasi, atau gelombang sudut di belakang Hya. */
  decor?: 'waves' | 'corner';
  /** Header menampilkan logo dan tagline HyTrack (seperti di login), bukan judul dan subjudul. */
  brand?: boolean;
  /** Aksi utama layar, disematkan di bawah menggantikan navigasi bawah (Figma 22:2). */
  action?: ReactNode;
  className?: string;
}) {
  const { url, props, flash } = usePage();
  // Halaman prototipe berada di bawah /prototipe; navigasi tetap menyorot tab yang sama.
  const path = url.split('?')[0].replace(/^\/prototipe(?=\/|$)/, '') || '/';
  const { visible: guiding } = useGuide(guide);
  useTuckedFab(url);
  const active =
    path === '/'
      ? 'home'
      : path.startsWith('/akun') || path.startsWith('/bantuan')
        ? 'user'
        : 'ticket';
  return (
    <div
      className={`app-shell ${hya ? 'chat-shell' : ''} ${queue ? 'queue-shell' : ''} ${guiding ? 'guide-active' : ''} ${decor ? `decor-${decor}` : ''} ${className}`}
    >
      <div className="demo-banner">Data contoh · Tidak terhubung ke sistem rumah sakit</div>
      <header className="page-header">
        {back && (
          <Link className="icon-button back" href={back} aria-label="Kembali">
            <Icon name="back" />
          </Link>
        )}
        {hya && <Avatar />}
        {brand ? (
          <div className="lockup">
            <img src="/assets/logo-hytrack.png" alt="" width={72} height={54} />
            <div>
              <h1 className="lockup-name">{title}</h1>
              <p className="lockup-tagline">TEMAN PERJALANAN BEROBAT</p>
            </div>
          </div>
        ) : (
          <div className="heading">
            <h1>{title}</h1>
            {subtitle && <p>{subtitle}</p>}
          </div>
        )}
        {hya ? (
          <Link href="/kunjungan" className="icon-button close" aria-label="Tutup Hya">
            <Icon name="close" />
          </Link>
        ) : (
          !back &&
          !bare && (
            <Link
              href="/notifikasi"
              className={`icon-button ${props.unread ? 'has-unread' : ''}`}
              aria-label={props.unread ? `Notifikasi, ${props.unread} belum dibaca` : 'Notifikasi'}
            >
              <Icon name="bell" />
            </Link>
          )
        )}
      </header>
      <main id="main" className="page-content">
        {flash.error && (
          <Notice tone="warning" role="alert">
            {flash.error}
          </Notice>
        )}
        {flash.status && <Notice role="status">{flash.status}</Notice>}
        {guide && <GuideHint step={guide} />}
        {children}
      </main>
      {!hya && !bare && (
        <Link href="/hya" className="hya-fab" aria-label="Tanya Hya">
          <Avatar large />
        </Link>
      )}
      {action ? (
        <div className="action-bar">{action}</div>
      ) : (
        !hya &&
        (!bare || nav) && (
          <nav className="bottom-nav" aria-label="Navigasi utama">
            {[
              { href: '/', icon: 'home', label: 'Beranda' },
              { href: '/kunjungan', icon: 'ticket', label: 'Kunjungan' },
              { href: '/akun', icon: 'user', label: 'Akun' },
            ].map((item) => (
              <Link
                href={item.href}
                key={item.href}
                aria-current={active === item.icon ? 'page' : undefined}
              >
                <span className="nav-marker">
                  <Icon name={item.icon} />
                </span>
                <span>{item.label}</span>
              </Link>
            ))}
          </nav>
        )
      )}
    </div>
  );
}
/**
 * Halaman tidak menyediakan ruang untuk gelembung Hya, jadi bagian terakhirnya tepat di atas navigasi.
 * Gelembung menyingkir dari QR check-in di mana pun posisinya agar kode tetap bisa dipindai,
 * dan, setelah digulir sampai akhir, dari kontrol atau teks apa pun yang akan tertutup olehnya.
 */
function useTuckedFab(url: string) {
  useEffect(() => {
    const fab = document.querySelector<HTMLElement>('.hya-fab');
    if (!fab) return;
    let frame = 0;
    const check = () => {
      frame = 0;
      const atEnd = innerHeight + scrollY >= document.documentElement.scrollHeight - 2;
      const box = fab.getBoundingClientRect();
      const under = (selector: string) =>
        [...document.querySelectorAll(selector)].some((element) => {
          const b = element.getBoundingClientRect();
          return (
            b.right > box.left && b.left < box.right && b.bottom > box.top && b.top < box.bottom
          );
        });
      const covers =
        under('main .ticket-qr') ||
        (atEnd && under('main :is(a, button, input, select, p, li, h2, h3)'));
      fab.classList.toggle('is-tucked', covers);
    };
    const queue = () => {
      frame ||= requestAnimationFrame(check);
    };
    const resize = new ResizeObserver(queue);
    resize.observe(document.body);
    addEventListener('scroll', queue, { passive: true });
    addEventListener('resize', queue);
    return () => {
      cancelAnimationFrame(frame);
      resize.disconnect();
      removeEventListener('scroll', queue);
      removeEventListener('resize', queue);
    };
  }, [url]);
}
export function HyaHelp({ title = 'Ada yang bisa Hya bantu?', avatar = false, large = false }) {
  // Akun (Figma 43:2 frame 16): kartu lebih tinggi, judul dua baris, potret Hya di kanan.
  if (large)
    return (
      <Link href="/hya" className="hya-help large">
        <span>
          <strong>
            Ada yang bisa
            <br />
            Hya bantu?
          </strong>
          <small>Panduan antrean dan arah layanan.</small>
        </span>
        <Avatar large />
      </Link>
    );
  return (
    <Link href="/hya" className={`hya-help ${avatar ? 'with-avatar' : ''}`}>
      {avatar && <Avatar large />}
      <span>
        <strong>{title}</strong>
        <small>Tanya Hya</small>
      </span>
      <Icon name="arrow" />
    </Link>
  );
}
