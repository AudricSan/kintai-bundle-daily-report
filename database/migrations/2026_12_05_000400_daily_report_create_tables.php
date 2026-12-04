<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tables du bundle « rapports journaliers », dans la base de chaque organisation où il est activé :
 *  - daily_report_rapports : un rapport par magasin et par jour (index unique ; suppression définitive, pour pouvoir
 *    recréer le jour). Les montants sont des centimes entiers. `status` : draft, submitted, validated ; `validated_by`
 *    nul avec `validated_at` renseigné = validation automatique. `return_reason` : motif du dernier renvoi au brouillon.
 *  - daily_report_reglages : réglages d'un magasin (le bundle ne peut pas ajouter de colonne à `stores`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_report_rapports', function (Blueprint $table) {
            $table->id();
            // Pas de clés étrangères : les tables du noyau ne sont pas la propriété du bundle.
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('author_id');
            // Jour local du magasin (AAAA-MM-JJ).
            $table->date('report_date');
            $table->unsignedBigInteger('sales_cents')->default(0);
            $table->unsignedInteger('customer_count')->default(0);
            $table->unsignedBigInteger('labor_cost_cents')->default(0);
            $table->unsignedBigInteger('waste_cents')->default(0);
            $table->text('notes')->nullable();
            $table->string('status', 10)->default('draft');
            $table->dateTime('submitted_at')->nullable();
            $table->unsignedBigInteger('validated_by')->nullable();
            $table->dateTime('validated_at')->nullable();
            $table->text('return_reason')->nullable();
            $table->unsignedBigInteger('returned_by')->nullable();
            $table->dateTime('returned_at')->nullable();
            $table->timestamps();

            $table->unique(['store_id', 'report_date']);
            $table->index(['store_id', 'status', 'report_date']);
            $table->index(['author_id', 'report_date']);
        });

        Schema::create('daily_report_reglages', function (Blueprint $table) {
            $table->unsignedBigInteger('store_id')->primary();
            $table->boolean('actif')->default(true);
            // Heure locale « HH:MM » à partir de laquelle le rapport de la veille est validé d'office ; nul = pas de validation automatique.
            $table->string('heure_validation_auto', 5)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_report_reglages');
        Schema::dropIfExists('daily_report_rapports');
    }
};
