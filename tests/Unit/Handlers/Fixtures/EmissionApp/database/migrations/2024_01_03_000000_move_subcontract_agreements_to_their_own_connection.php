<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// larastan/larastan#2550, folded into one file: the table moves from the default connection to its own.
return new class extends Migration {
    public function up(): void
    {
        Schema::create('subcontract_agreements', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid');
        });

        Schema::connection('subcontract_agreements')->create('subcontract_agreements', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid');
            $table->unsignedTinyInteger('version');
            $table->string('status');
        });

        Schema::dropIfExists('subcontract_agreements');
    }
};
