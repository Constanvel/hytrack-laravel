import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';

const FAILED = 'Permintaan gagal diproses server. Belum ada konfirmasi; coba lagi.';
const HTTP_ERRORS: Record<number, string> = {
  403: 'Akun Anda tidak memiliki akses untuk tindakan ini.',
  404: 'Data tidak ditemukan, mungkin sudah dihapus. Tutup lalu muat ulang halaman.',
};

/**
 * Dialog konfirmasi untuk setiap penghapusan (Figma 31:273), dan untuk aksi lain yang perlu
 * bertanya dulu. Memakai <dialog> modal bawaan browser, jadi fokus tetap di dalam dan Esc
 * membatalkan. Dialog mengirim request-nya sendiri dan tetap terbuka sampai server menerima.
 */
export function DeleteDialog({
  url,
  method = 'delete',
  data,
  tone = 'danger',
  icon = '/assets/trash.svg',
  title,
  description,
  name,
  details,
  note,
  confirmLabel = 'Hapus data',
  busyLabel = 'Menghapus…',
  cancelLabel = 'Batal',
  onClose,
}: {
  url: string;
  method?: 'delete' | 'post';
  data?: Record<string, string>;
  /** primary: aksi yang tidak menghapus apa pun, dengan warna utama brand. */
  tone?: 'danger' | 'primary';
  icon?: string;
  title: string;
  description: string;
  /** Data yang sedang diproses, dan baris-baris keterangan di bawahnya pada kartu. */
  name: string;
  details: string[];
  /** Apa yang terjadi selanjutnya; berupa daftar bila efeknya lebih dari satu. */
  note: string | string[];
  confirmLabel?: string;
  busyLabel?: string;
  cancelLabel?: string;
  onClose: () => void;
}) {
  const dialog = useRef<HTMLDialogElement>(null);
  const cancel = useRef<HTMLButtonElement>(null);
  // Memakai ref, bukan state: klik kedua bisa datang sebelum React merender tombol yang dinonaktifkan.
  const locked = useRef(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  useEffect(() => {
    if (!dialog.current?.open) dialog.current?.showModal();
    cancel.current?.focus();
  }, []);

  /** Menjalankan animasi penutupan; event close milik dialog lalu memanggil onClose. */
  async function close() {
    locked.current = true;
    const node = dialog.current;
    if (!node) return onClose();
    node.classList.add('closing');
    // Kosong bila pengunjung meminta gerakan dikurangi, jadi langsung selesai. Timer ini menangani
    // halaman yang frame-nya diperlambat: menutup dialog tidak boleh menunggu repaint.
    await Promise.race([
      Promise.allSettled(node.getAnimations().map((animation) => animation.finished)),
      new Promise((resolve) => setTimeout(resolve, 300)),
    ]);
    node.close(); // browser mengembalikan fokus ke tombol yang membuka dialog
    // Data yang dihapus ikut menghapus tombol itu: lanjutkan dari atas halaman.
    if (document.activeElement === document.body || node.contains(document.activeElement)) {
      const main = document.getElementById('main');
      main?.setAttribute('tabindex', '-1');
      main?.focus({ preventScroll: true });
    }
  }
  function dismiss() {
    if (!locked.current) void close();
  }
  function submit() {
    if (locked.current) return;
    locked.current = true;
    let done = false;
    const fail = (message: string) => {
      setError(message);
      return false;
    };
    router.visit(url, {
      method,
      data,
      preserveScroll: true,
      preserveState: true,
      onStart: () => {
        setBusy(true);
        setError('');
      },
      onSuccess: (page) => {
        // Aturan bisnis yang dilanggar mengarahkan kembali dengan flash.error: tidak ada yang berubah.
        if (page.flash.error) return void fail(String(page.flash.error));
        done = true;
        void close();
      },
      onError: (errors) => void fail(Object.values(errors)[0] ?? FAILED),
      // Mengembalikan false mempertahankan halaman ini, alih-alih menggantinya dengan layar error.
      onHttpException: (response) => fail(HTTP_ERRORS[response.status] ?? FAILED),
      onNetworkError: () =>
        fail('Koneksi ke server terputus. Perubahan belum terkonfirmasi; coba lagi.'),
      onFinish: () => {
        if (done) return;
        locked.current = false;
        setBusy(false);
      },
    });
  }
  const effects = Array.isArray(note) ? note : [note];
  // Ditempel di <body>, jadi style halaman tidak bisa memengaruhinya dan setiap layar menampilkan dialog yang sama.
  return createPortal(
    <dialog
      ref={dialog}
      className={`delete-dialog ${tone}`}
      aria-labelledby="delete-title"
      aria-describedby="delete-detail delete-note"
      onKeyDown={(event) => {
        if (event.key !== 'Escape') return;
        event.preventDefault();
        dismiss();
      }}
      // Cara membatalkan lainnya, seperti gestur kembali di Android.
      onCancel={(event) => {
        event.preventDefault();
        dismiss();
      }}
      onClose={onClose}
    >
      <span className="delete-mark" aria-hidden="true">
        <img src={icon} alt="" width={28} height={28} />
      </span>
      <h2 id="delete-title">{title}</h2>
      <p id="delete-detail">{description}</p>
      <div className="delete-target">
        <strong>{name}</strong>
        {details.map((line) => (
          <span key={line}>{line}</span>
        ))}
      </div>
      <ul id="delete-note" className={effects.length > 1 ? 'delete-note list' : 'delete-note'}>
        {effects.map((effect) => (
          <li key={effect}>{effect}</li>
        ))}
      </ul>
      {error && (
        <p className="field-error" role="alert">
          {error}
        </p>
      )}
      {/* aria-disabled menjaga fokus di tombol, jadi Esc dan Tab tetap di dalam saat sedang memproses. */}
      <div className="delete-actions">
        <button
          ref={cancel}
          type="button"
          className="delete-cancel"
          aria-disabled={busy}
          onClick={dismiss}
        >
          {cancelLabel}
        </button>
        <button type="button" className="delete-confirm" aria-disabled={busy} onClick={submit}>
          {busy ? busyLabel : confirmLabel}
        </button>
      </div>
    </dialog>,
    document.body,
  );
}
