<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// larastan/larastan#2550: the table lives on its own connection, next to a smaller copy on the default one.
return new class extends Migration {
    public function up(): void
    {
        Schema::connection('subcontract_agreements')->create('subcontract_agreements', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid');
            $table->unsignedTinyInteger('version');
            $table->string('status');
        });

        Schema::create('subcontract_agreements', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid');
        });
    }
};
