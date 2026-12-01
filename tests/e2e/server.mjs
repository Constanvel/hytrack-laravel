// Mengisi database yang disebut di DB_DATABASE, menyimpan snapshot di sebelahnya untuk reset per tes
// (lihat hytrack.spec.ts), lalu menjalankan Laravel dengan server bawaan PHP.
// `php artisan serve` tidak dipakai karena menghapus environment variable ini.
import { execFileSync, spawn } from 'node:child_process';
import { copyFileSync, writeFileSync } from 'node:fs';

const { DB_DATABASE: database, E2E_PORT: port } = process.env;
writeFileSync(database, '');
execFileSync('php', ['artisan', 'migrate:fresh', '--seed', '--force'], { stdio: 'inherit' });
copyFileSync(database, database.replace(/\.sqlite$/, '-seed.sqlite'));

const router = '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php';
// Server bawaan PHP melayani satu request sekaligus, jadi opcache berpengaruh di sini.
const opcache = ['-d', 'zend_extension=opcache', '-d', 'opcache.enable_cli=1'];
spawn('php', [...opcache, '-S', `127.0.0.1:${port}`, router], {
  cwd: 'public',
  stdio: 'inherit',
}).on('exit', (code) => process.exit(code ?? 0));
