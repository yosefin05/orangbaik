<?php

use App\Support\IndonesianPhoneNumber;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private array $columns = [
        'users' => 'nomor',
        'donasi' => 'no_hp',
        'penggalang_dana' => 'no_telepon',
    ];

    public function up(): void
    {
        foreach ($this->columns as $table => $column) {
            if (!\Illuminate\Support\Facades\Schema::hasTable($table)
                || !\Illuminate\Support\Facades\Schema::hasColumn($table, $column)) {
                continue;
            }

            DB::table($table)
                ->select(['id', $column])
                ->whereNotNull($column)
                ->orderBy('id')
                ->chunkById(500, function ($rows) use ($table, $column): void {
                    foreach ($rows as $row) {
                        $normalized = IndonesianPhoneNumber::toLocal($row->{$column});
                        if ($normalized !== $row->{$column}) {
                            DB::table($table)->where('id', $row->id)->update([$column => $normalized]);
                        }
                    }
                });
        }
    }

    public function down(): void
    {
        foreach ($this->columns as $table => $column) {
            if (!\Illuminate\Support\Facades\Schema::hasTable($table)
                || !\Illuminate\Support\Facades\Schema::hasColumn($table, $column)) {
                continue;
            }

            DB::table($table)
                ->select(['id', $column])
                ->whereNotNull($column)
                ->orderBy('id')
                ->chunkById(500, function ($rows) use ($table, $column): void {
                    foreach ($rows as $row) {
                        $value = (string) $row->{$column};
                        if (preg_match('/^08[0-9]{7,11}$/', $value) === 1) {
                            DB::table($table)->where('id', $row->id)->update([
                                $column => '62' . substr($value, 1),
                            ]);
                        }
                    }
                });
        }
    }
};
