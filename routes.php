<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Kintai\Bundles\DailyReport\Http\RapportsController;

// Chargé dans le groupe du noyau : préfixe /extensions/daily-report, noms bundle.daily-report.*, middlewares web, auth et bundle.
// Le middleware ne dit que « droit détenu quelque part » : le droit par magasin est revérifié par `Rapports` (404 identique pour
// un rapport inconnu ou hors périmètre, 403 si l'action est interdite). La liste n'a pas de middleware de permission : sans
// `daily_report.view`, un auteur y voit ses propres rapports.
Route::get('/', [RapportsController::class, 'index'])->name('index');
Route::get('/nouveau', [RapportsController::class, 'create'])->middleware('permission:daily_report.create')->name('create');
Route::post('/', [RapportsController::class, 'store'])->middleware('permission:daily_report.create')->name('store');
Route::get('/reglages/{store}', [RapportsController::class, 'reglages'])->middleware('permission:daily_report.update')->whereNumber('store')->name('settings');
Route::post('/reglages/{store}', [RapportsController::class, 'enregistrerReglages'])->middleware('permission:daily_report.update')->whereNumber('store')->name('settings.save');
Route::get('/{rapport}', [RapportsController::class, 'show'])->whereNumber('rapport')->name('show');
Route::get('/{rapport}/modifier', [RapportsController::class, 'edit'])->whereNumber('rapport')->name('edit');
Route::post('/{rapport}/modifier', [RapportsController::class, 'update'])->whereNumber('rapport')->name('update');
Route::post('/{rapport}/soumettre', [RapportsController::class, 'soumettre'])->middleware('permission:daily_report.submit')->whereNumber('rapport')->name('submit');
Route::post('/{rapport}/valider', [RapportsController::class, 'valider'])->middleware('permission:daily_report.approve')->whereNumber('rapport')->name('validate');
Route::post('/{rapport}/renvoyer', [RapportsController::class, 'renvoyer'])->middleware('permission:daily_report.approve')->whereNumber('rapport')->name('return');
Route::post('/{rapport}/supprimer', [RapportsController::class, 'supprimer'])->middleware('permission:daily_report.delete')->whereNumber('rapport')->name('destroy');
