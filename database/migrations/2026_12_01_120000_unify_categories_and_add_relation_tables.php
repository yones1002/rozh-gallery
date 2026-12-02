<?php

use App\Support\CategoryUnification;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        (new CategoryUnification)->up();
    }

    public function down(): void
    {
        (new CategoryUnification)->down();
    }
};
