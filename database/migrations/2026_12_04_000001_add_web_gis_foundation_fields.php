<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'google_id')) {
                $table->string('google_id')->nullable()->unique()->after('email');
            }

            if (! Schema::hasColumn('users', 'role')) {
                $table->string('role')->default('Bidang KSI')->after('password');
            }

            if (! Schema::hasColumn('users', 'bidang')) {
                $table->string('bidang')->default('Bidang KSI')->after('role');
            }
        });

        Schema::table('potensi', function (Blueprint $table) {
            if (! Schema::hasColumn('potensi', 'kecamatan')) {
                $table->string('kecamatan')->nullable()->index()->after('alamat');
            }

            if (! Schema::hasColumn('potensi', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        if (Schema::hasColumn('potensi', 'user_id')) {
            Schema::table('potensi', function (Blueprint $table) {
                $table->dropForeign(['user_id']);
            });

            Schema::table('potensi', function (Blueprint $table) {
                $table->foreignId('user_id')->nullable()->change();
            });

            Schema::table('potensi', function (Blueprint $table) {
                $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('potensi', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropColumn(['kecamatan', 'deleted_at']);
        });

        Schema::table('potensi', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable(false)->change();
        });

        Schema::table('potensi', function (Blueprint $table) {
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['google_id']);
            $table->dropColumn(['google_id', 'role', 'bidang']);
        });
    }
};
