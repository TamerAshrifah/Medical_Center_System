<?php

use App\Enums\UnavailabilityReasonTypeEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('unavailabilities', function (Blueprint $table) {
            $table->id();

            // Polymorphic owner: doctor or admin (medical-center administrator).
            $table->string('maker_type');
            $table->unsignedBigInteger('maker_id');
            $table->index(['maker_type', 'maker_id']);

            $table->date('from_date');
            $table->date('to_date');
            $table->enum('reason_type', array_column(UnavailabilityReasonTypeEnum::cases(), 'value'));
            $table->text('justification')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unavailabilities');
    }
};
