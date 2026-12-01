import { Link, router, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Avatar, Notice } from '@/components/ui';
import { BOOKINGS } from './bookings';
import { CLINICS } from './clinic-admin';
import { syncLabel, useLive } from '@/lib/live';

export const SCAN = 'Scan QR kedatangan';
export const EXAM = 'Pemeriksaan dokter';
export const SUPPORT = 'Pelayanan penunjang';

export type Room = 'desk' | 'doctor' | 'support' | 'pharmacy';

/** Breadcrumb under "Pelayanan" (Figma 43:2 frames 11, 18, 21–23; 47:2 frames 31–37). */
const CRUMBS: Record<string, string> = {
  [SCAN]: 'Check-in kedatangan',
  'Antrean poli': 'Rawat jalan',
  [EXAM]: 'Dokter',
  [SUPPORT]: 'Penunjang',
};
const crumb = (section: string) => CRUMBS[section] ?? section;

const ROOM_LABEL: Record<Room, string> = {
  desk: 'RUANG PETUGAS',
  doctor: 'RUANG DOKTER',
  support: 'RUANG PENUNJANG',
  pharmacy: 'RUANG FARMASI',
};

/**
 * Figma 47:2 frame 11/22: meja petugas memuat check-in, booking, dan data poliklinik di sekitar
 * bagian klinis; frame 31–32 menampilkan ruang dokter yang hanya berisi bagian klinis.
 */
export function staffSections(room: Room) {
  const clinical = [
    'Antrean poli',
    EXAM,
    SUPPORT,
    'Alur pelayanan',
    'Farmasi',
    'Riwayat aktivitas',
  ];
  return room === 'desk' ? [SCAN, ...clinical, BOOKINGS, CLINICS] : clinical;
}

/** "Rabu, 4 November 2026" → "4 Nov 2026" (Figma 43:2 filters). */
export const shortDate = (today?: string) => {
  const [day, month, year] = (today ?? '').replace(/^[^,]+,\s*/, '').split(' ');
  return month ? `${day} ${month.slice(0, 3)} ${year}` : '';
};

export function DashboardShell({
  management = false,
  section,
  onSection,
  status,
  room = 'desk',
  children,
}: {
  management?: boolean;
  room?: Room;
  section: string;
  onSection: (section: string) => void;
  /** Pengganti baris status koneksi (manajemen: "Pembaruan terakhir …"). */
  status?: string;
  children: ReactNode;
}) {
  const { props, flash } = usePage();
  const { auth, today } = props;
  const live = useLive();
  // Figma 43:2 frame 18 dan 21–23 berisi lima bagian petugas; booking dan data poliklinik
  // adalah fitur PRD yang sudah ada tanpa frame, jadi diletakkan setelah kelima bagian itu.
  const items = management
    ? ['Ringkasan layanan', 'Waktu tunggu', 'Kinerja poliklinik', 'Laporan']
    : staffSections(room);
  return (
    <div className="dashboard">
      <aside className="dashboard-sidebar">
        <Link className="brand" href="/">
          HyTrack
        </Link>
        <p className="sidebar-label">{management ? 'MANAJEMEN LAYANAN' : ROOM_LABEL[room]}</p>
        <nav aria-label={management ? 'Navigasi manajemen' : 'Navigasi petugas'}>
          {items.map((item) => (
            <button
              key={item}
              aria-current={item === section ? 'page' : undefined}
              onClick={() => onSection(item)}
            >
              {item}
            </button>
          ))}
        </nav>
        {/* "Mulai alur pasien →": setiap kunjungan dimulai dari check-in kedatangan. */}
        {!management && room === 'desk' && (
          <button className="sidebar-start" onClick={() => onSection(SCAN)}>
            Mulai alur pasien →
          </button>
        )}
        <div className="sidebar-footer">
          <Avatar />
          <div className="sidebar-account">
            <strong>{auth?.name}</strong>
            <button onClick={() => router.post('/keluar')}>Keluar</button>
          </div>
        </div>
      </aside>
      <div className="dashboard-body">
        <header className="dashboard-topbar">
          <span>{management ? `Analitik / ${section}` : `Pelayanan / ${crumb(section)}`}</span>
          <strong role="status" className={live.online ? undefined : 'offline'}>
            {status ??
              (live.online ? `● Terhubung  ·  ${live.syncedAt.slice(0, 5)} WIB` : syncLabel(live))}
          </strong>
          {/* Figma 43:2: tanggal tanpa nama hari. */}
          <span>{today?.replace(/^[^,]+,\s*/, '')}</span>
        </header>
        <main id="main" className="dashboard-main">
          {/* Pemindai menampilkan error-nya sendiri di samping kamera. */}
          {flash.error && section !== SCAN && (
            <Notice tone="warning" role="alert">
              {flash.error}
            </Notice>
          )}
          {children}
        </main>
      </div>
    </div>
  );
}

/** Judul halaman dengan subjudulnya dan pil atau tombol di kanan. */
export function DashboardTitle({
  title,
  subtitle,
  aside,
  flat = false,
  className = '',
}: {
  title: string;
  subtitle: string;
  aside?: ReactNode;
  /** Frame 21–26: pil 46px dan subjudul yang lebih rapat. */
  flat?: boolean;
  className?: string;
}) {
  return (
    <div className={`dashboard-title ${flat ? 'flat' : ''} ${className}`}>
      <div>
        <h1>{title}</h1>
        <p className="muted">{subtitle}</p>
      </div>
      {aside}
    </div>
  );
}

/** Kartu metrik. Nama class memilih bar aksen (mint, slate, olive) dan tata letaknya. */
export function Stat({
  label,
  value,
  detail,
  className = '',
  tone,
}: {
  label: string;
  value: string;
  detail: string;
  className?: string;
  tone?: 'warm' | 'good';
}) {
  return (
    <section className={`stat-card ${className}`}>
      <p>{label}</p>
      <strong className={tone}>{value}</strong>
      <small>{detail}</small>
    </section>
  );
}

/** Jumlah baris per halaman dan potongan data untuk halaman saat ini. */
export function pageOf<T>(rows: T[], page: number, size: number) {
  const pages = Math.max(1, Math.ceil(rows.length / size));
  const current = Math.min(page, pages);
  const start = (current - 1) * size;
  return {
    pages,
    current,
    rows: rows.slice(start, start + size),
    from: start + 1,
    to: start + size,
  };
}

/** "←  1  2  3  …  16  →" (Figma 43:2 tables). */
export function Pager({
  page,
  pages,
  onPage,
}: {
  page: number;
  pages: number;
  onPage: (page: number) => void;
}) {
  if (pages < 2) return null;
  // 0 menandai celah.
  const shown =
    pages <= 5
      ? [...Array(pages).keys()].map((i) => i + 1)
      : page <= 3
        ? [1, 2, 3, 0, pages]
        : page >= pages - 2
          ? [1, 0, pages - 2, pages - 1, pages]
          : [1, 0, page, 0, pages];
  return (
    <nav className="pager" aria-label="Halaman">
      <button
        aria-label="Halaman sebelumnya"
        disabled={page === 1}
        onClick={() => onPage(page - 1)}
      >
        ←
      </button>
      {shown.map((item, index) =>
        item ? (
          <button
            key={item}
            aria-current={item === page ? 'page' : undefined}
            onClick={() => onPage(item)}
          >
            {item}
          </button>
        ) : (
          <span key={`gap-${index}`}>…</span>
        ),
      )}
      <button
        aria-label="Halaman berikutnya"
        disabled={page === pages}
        onClick={() => onPage(page + 1)}
      >
        →
      </button>
    </nav>
  );
}
