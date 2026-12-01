import {
  useLayoutEffect,
  useRef,
  useState,
  type InputHTMLAttributes,
  type ReactNode,
  type Ref,
} from 'react';

/** Bingkai bersama layar login dan daftar (Figma 00a / 00b). */
export function AuthPage({
  title,
  intro,
  compact = false,
  className = '',
  children,
}: {
  title: string;
  intro: ReactNode;
  /** Form daftar punya lebih banyak kolom, jadi desain merapatkan padding atas dan jarak antarbagian. */
  compact?: boolean;
  className?: string;
  children: ReactNode;
}) {
  return (
    <div className={`auth-page ${compact ? 'auth-compact' : ''} ${className}`}>
      <main id="main" className="auth-main">
        <header className="auth-identity">
          <div className="lockup">
            <img src="/assets/logo-hytrack.png" alt="" width={72} height={54} />
            <div>
              <p className="lockup-name">HyTrack</p>
              <p className="lockup-tagline">TEMAN PERJALANAN BEROBAT</p>
            </div>
          </div>
          <div className="auth-intro">
            <h1>{title}</h1>
            <p>{intro}</p>
          </div>
        </header>
        {children}
      </main>
    </div>
  );
}

type InputProps = InputHTMLAttributes<HTMLInputElement> & {
  label: string;
  name: string;
  error?: string;
  icon?: 'phone';
  children?: ReactNode;
  ref?: Ref<HTMLInputElement>;
};

export function AuthInput({ label, name, error, icon, children, ...input }: InputProps) {
  const id = `auth-${name}`;
  return (
    <div className="auth-field">
      <label htmlFor={id}>{label}</label>
      <span className="auth-input">
        {icon && <img src={`/assets/${icon}.png`} alt="" width={31} height={20} />}
        <input
          id={id}
          name={name}
          aria-invalid={!!error}
          aria-describedby={error ? `${id}-error` : undefined}
          {...input}
        />
        {children}
      </span>
      {error && (
        <p id={`${id}-error`} className="field-error" role="alert">
          {error}
        </p>
      )}
    </div>
  );
}

export function PasswordInput(props: Omit<InputProps, 'type' | 'icon' | 'children' | 'ref'>) {
  const [visible, setVisible] = useState(false);
  const input = useRef<HTMLInputElement>(null);
  const caret = useRef<[number | null, number | null]>(null);
  // Mengganti tipe input bisa mereset seleksi; kembalikan kursor ke posisi semula.
  useLayoutEffect(() => {
    const field = input.current;
    if (field && caret.current && document.activeElement === field)
      field.setSelectionRange(...caret.current);
    caret.current = null;
  }, [visible]);
  return (
    <AuthInput {...props} ref={input} type={visible ? 'text' : 'password'}>
      <button
        type="button"
        className="auth-eye"
        aria-label={visible ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'}
        aria-pressed={visible}
        // Tekanan mouse/sentuhan menjaga fokus (dan kursor) di kolom; pengguna keyboard tetap bisa Tab ke sini.
        onMouseDown={(e) => e.preventDefault()}
        onClick={() => {
          const field = input.current;
          if (field) caret.current = [field.selectionStart, field.selectionEnd];
          setVisible((shown) => !shown);
        }}
      >
        <img src="/assets/eye.png" alt="" width={31} height={20} />
      </button>
    </AuthInput>
  );
}

/** Belum ada reset mandiri atau halaman bantuan publik: bantuan akun dilakukan di rumah sakit. */
export const ACCOUNT_HELP =
  'Hubungi petugas pendaftaran rumah sakit untuk bantuan akun, termasuk mengatur ulang kata sandi.';
