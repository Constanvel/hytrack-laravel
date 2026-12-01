<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Supabase membuka setiap tabel di schema public lewat Data API (PostgREST) untuk role anon
 * dan authenticated. HyTrack hanya mengakses Postgres dari Laravel di server, jadi role itu
 * tidak diberi akses sama sekali: hak akses dicabut, row level security aktif tanpa policy
 * (Laravel terhubung sebagai pemilik tabel, yang tidak dibatasi RLS), dan hal yang sama untuk
 * tabel dari migrasi berikutnya. Tidak melakukan apa pun di MySQL, SQLite, atau server Postgres
 * yang tidak punya role tersebut (Neon, lokal).
 */
return new class extends Migration
{
    private const ROLES = 'anon, authenticated';

    public function up(): void
    {
        if (! $this->supabase()) {
            return;
        }

        foreach ($this->tables() as $table) {
            DB::statement("ALTER TABLE public.\"{$table}\" ENABLE ROW LEVEL SECURITY");
            DB::statement("REVOKE ALL ON TABLE public.\"{$table}\" FROM ".self::ROLES);
        }
        DB::statement('REVOKE ALL ON ALL SEQUENCES IN SCHEMA public FROM '.self::ROLES);
        DB::statement('ALTER DEFAULT PRIVILEGES IN SCHEMA public REVOKE ALL ON TABLES FROM '.self::ROLES);
        DB::statement('ALTER DEFAULT PRIVILEGES IN SCHEMA public REVOKE ALL ON SEQUENCES FROM '.self::ROLES);
        DB::statement('ALTER DEFAULT PRIVILEGES IN SCHEMA public REVOKE ALL ON FUNCTIONS FROM '.self::ROLES);
    }

    /** Akses tetap tertutup saat rollback: membuka data pasien ke API publik tidak pernah diinginkan. */
    public function down(): void {}

    private function supabase(): bool
    {
        return DB::getDriverName() === 'pgsql'
            && DB::scalar("SELECT count(*) FROM pg_roles WHERE rolname IN ('anon', 'authenticated')") == 2;
    }

    /** @return list<string> */
    private function tables(): array
    {
        return array_map(fn ($row) => $row->tablename,
            DB::select("SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename"));
    }
};
