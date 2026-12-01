export type VisitStage =
  | 'booked'
  | 'waiting'
  | 'serving'
  | 'laboratory'
  | 'pharmacy'
  | 'completed'
  | 'no_show'
  | 'cancelled';

/** Yang boleh dilihat pendamping keluarga: progres dan lokasi saja. */
export interface VisitProgress {
  ticket: string;
  clinic: string;
  room: string | null;
  stage: VisitStage;
  ahead: number;
  waitRange: string | null;
  serving: string | null;
  pharmacy: {
    status: 'received' | 'preparing' | 'checking' | 'ready' | 'completed';
    label: string;
    pickupNumber: string;
    receivedAt: string | null;
    readyIn: string | null;
    readyBetween: string | null;
  } | null;
  examinedAt: string | null;
  syncedAt: string | null;
  patientName: string;
}
export interface Visit extends VisitProgress {
  doctor: string;
  dateLabel: string;
  time: string;
  isToday: boolean;
  checkInCode: string;
  /** Payload bertanda tangan yang digambar sebagai QR check-in (App\Support\CheckInTicket). */
  checkInQr: string;
  /** Jam server saat petugas mengonfirmasi kedatangan, "09.12". */
  checkedInAt: string | null;
  /** Diisi saat petugas membatalkan booking. */
  cancelReason: string | null;
  checkInBy: string | null;
  leaveBy: string | null;
  leadMinutes: number;
  travelMinutes: number;
  companionActive: boolean;
  laboratoryDone: boolean;
}
/** Yang dilihat pendamping yang sudah menerima undangan (VisitView::forCompanion, Figma 27:303). */
export interface CompanionProgress extends VisitProgress {
  phone: string | null;
  checkedInAt: string | null;
  place: string;
  placeDetail: string | null;
  timeline: { label: string; time: string | null; current: boolean }[];
  next: string;
  /** "Hari ini" atau tanggal layanan, dan sesi praktik dokter "08.00–12.00". */
  day: string;
  schedule: string;
  endsAt: string;
}
/** Tiket yang dikenali pemindai petugas, sebelum check-in dikonfirmasi. */
export interface ScannedTicket {
  /** booked: boleh dikonfirmasi · checked_in: sudah tercatat · no_show: tidak bisa dipakai. */
  state: 'booked' | 'checked_in' | 'no_show';
  checkedInAt: string | null;
  checkedInBy: string | null;
  code: string;
  name: string;
  ticket: string;
  clinic: string;
  doctor: string;
  schedule: string;
  date: string;
  deadline: string | null;
}

declare module '@inertiajs/core' {
  export interface InertiaConfig {
    sharedPageProps: {
      hospital: string;
      demo: boolean;
      pollSeconds: number;
      today: string;
      now: string;
      /** Jam server saat respons dibuat, "09.12.45": sinkron terakhir yang berhasil. */
      syncedAt: string;
      auth: {
        role: 'patient' | 'staff' | 'manager';
        name: string;
        phone: string | null;
        unit: string | null;
      } | null;
      visit: Visit | null;
      unread: number;
      /** Kunjungan yang sedang didampingi akun ini. */
      following: number;
    };
    flashDataType: { status?: string; error?: string; shareLink?: string; scan?: ScannedTicket };
  }
}
