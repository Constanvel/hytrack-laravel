import type { FormDataConvertible } from '@inertiajs/core';
import { router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { Visit } from '@/types';

/** Kunjungan aktif masih butuh perhatian pasien; yang sudah selesai tidak. */
export function isActive(visit: Visit | null): visit is Visit {
  return (
    !!visit &&
    visit.stage !== 'completed' &&
    visit.stage !== 'no_show' &&
    visit.stage !== 'cancelled'
  );
}

/** "Ruang A-204 · Gedung A, lantai 2" → ["Ruang A-204", "Gedung A, lantai 2"]. */
export function splitRoom(room: string | null): [string, string] {
  const [name, ...rest] = (room ?? 'Lokasi dikonfirmasi petugas').split(' · ');
  return [name, rest.join(' · ')];
}

/** Kunjungan yang bukan latar belakang (kirim formulir, navigasi) yang sedang berjalan. Reload bersifat asinkron. */
let actionsInFlight = 0;
let watching = false;
function watchActions() {
  if (watching) return;
  watching = true;
  router.on('start', (event) => {
    if (!event.detail.visit.async) actionsInFlight++;
  });
  router.on('finish', (event) => {
    if (!event.detail.visit.async) actionsInFlight = Math.max(0, actionsInFlight - 1);
  });
}

/** Header CSRF untuk pemanggilan fetch(), dari cookie XSRF-TOKEN Laravel (seperti yang dilakukan Inertia). */
export function csrfHeader(): Record<string, string> {
  const token = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)?.[1];
  return token ? { 'X-XSRF-TOKEN': decodeURIComponent(token) } : {};
}

/**
 * Mengirim POST JSON dan langsung mengembalikan jawaban server, tanpa data flash sesi, sehingga
 * hasilnya tidak bisa diambil oleh refresh di latar belakang. Dipakai pemindai check-in.
 */
export async function postJson<T>(
  url: string,
  data: Record<string, string>,
): Promise<{ ok: true; data: T } | { ok: false; message: string }> {
  let response: Response;
  try {
    response = await fetch(url, {
      method: 'POST',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...csrfHeader(),
      },
      body: JSON.stringify(data),
    });
  } catch {
    return { ok: false, message: 'Koneksi ke server terputus. Coba lagi.' };
  }
  const body = await response.json().catch(() => ({}));
  if (response.ok) return { ok: true, data: body as T };
  const firstError = body.errors ? (Object.values(body.errors)[0] as string[])[0] : null;
  return {
    ok: false,
    message:
      response.status === 419
        ? 'Sesi berakhir. Muat ulang halaman lalu masuk kembali.'
        : response.status === 403
          ? 'Akses ditolak. Hanya petugas yang dapat mencatat kehadiran.'
          : (firstError ?? body.message ?? 'Permintaan gagal diproses.'),
  };
}

/**
 * Pelacakan antrean live: mengambil ulang props halaman secara berkala. Ini polling, bukan
 * koneksi push, jadi data bisa tertinggal paling lama `pollSeconds`.
 */
export function useLive() {
  // syncedAt adalah jam server dari respons terakhir yang tiba, jadi nilainya tetap selama
  // koneksi terputus.
  const { pollSeconds, syncedAt } = usePage().props;
  const [online, setOnline] = useState(true);
  useEffect(() => {
    watchActions();
    const timer = window.setInterval(() => {
      // Refresh yang jatuh di antara sebuah aksi dan redirect-nya akan mengambil pesan flash aksi
      // itu (dan penulisan sesinya bisa membatalkannya), jadi tunggu giliran berikutnya.
      if (actionsInFlight > 0) return;
      router.reload({
        onSuccess: () => setOnline(true),
        onNetworkError: () => {
          setOnline(false);
          return false;
        },
      });
    }, pollSeconds * 1000);
    return () => window.clearInterval(timer);
  }, [pollSeconds]);
  useEffect(() => {
    const up = () => setOnline(true);
    const down = () => setOnline(false);
    window.addEventListener('online', up);
    window.addEventListener('offline', down);
    return () => {
      window.removeEventListener('online', up);
      window.removeEventListener('offline', down);
    };
  }, []);
  return { online, syncedAt };
}

/** "● Terhubung · Diperbarui 09.12.45" atau "○ Koneksi terputus · Data terakhir 09.12.45". */
export function syncLabel(live: { online: boolean; syncedAt: string }) {
  return live.online
    ? `● Terhubung · Diperbarui ${live.syncedAt}`
    : `○ Koneksi terputus · Data terakhir ${live.syncedAt}`;
}

export type Payload = Record<string, FormDataConvertible>;

/** Menjalankan aksi Laravel dan memberi tahu apakah aksinya masih berjalan. */
export function useAction() {
  const [busy, setBusy] = useState(false);
  // Error validasi dan koneksi terputus. Pelanggaran aturan datang sebagai flash.error.
  const [error, setError] = useState('');
  const run = (
    method: 'post' | 'put' | 'delete',
    url: string,
    // File otomatis dikirim sebagai multipart form data.
    data: Payload,
    onSuccess?: () => void,
  ) =>
    router.visit(url, {
      method,
      data,
      preserveScroll: true,
      // Mempertahankan state UI lokal (tab terbuka, pencarian, toggle) saat halaman dimuat ulang setelah aksi.
      preserveState: true,
      onStart: () => {
        setBusy(true);
        setError('');
      },
      onFinish: () => setBusy(false),
      onSuccess: (page) => {
        if (!page.flash.error) onSuccess?.();
      },
      onError: (errors) => setError(Object.values(errors)[0] ?? 'Permintaan gagal diproses.'),
      onNetworkError: () => {
        setError('Koneksi ke server terputus. Perubahan belum tersimpan; coba lagi.');
        return false;
      },
    });
  return {
    busy,
    error,
    clearError: () => setError(''),
    send: run,
    post: (url: string, data: Payload = {}) => run('post', url, data),
    destroy: (url: string) => run('delete', url, {}),
  };
}
