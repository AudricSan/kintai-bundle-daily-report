<?php

declare(strict_types=1);

namespace Kintai\Bundles\DailyReport\Tests;

use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\DatabaseTransactionsManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Events\Dispatcher;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;
use Illuminate\Translation\FileLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory as ValidationFactory;
use Kintai\Contract\Droits\DroitsMagasin;
use Kintai\Contract\Notifications\Notificateur;
use PHPUnit\Framework\TestCase as BaseTestCase;

/**
 * Mini-conteneur Illuminate : traducteur (langues du bundle), répartiteur d'événements et base SQLite en mémoire avec
 * les migrations du bundle, un faux `DroitsMagasin` lié au conteneur, plus les tables du noyau que le bundle lit (`users`,
 * `stores`, `store_user`, et `role_assignments` / `role_permissions` pour la seule recherche des détenteurs), reproduites avec
 * leurs colonnes utiles. L'intégration complète (activation par organisation,
 * propriétaire, noyau) est vérifiée par un test d'activation dans l'application.
 *
 * Acteurs usuels : 1 Alice, 2 Bob, 3 Carl, 4 Dora, 5 Eve ; magasins 1 et 2 (fuseau UTC par défaut).
 */
abstract class TestCase extends BaseTestCase
{
    protected Capsule $capsule;

    protected FauxNotificateur $notificateur;

    /** Faux service de droits du noyau, lié au conteneur (contrat, révision 6). */
    protected DroitsMagasinFaux $droitsMagasin;

    protected function setUp(): void
    {
        parent::setUp();

        $conteneur = new Container;
        Container::setInstance($conteneur);

        $chargeur = new FileLoader(new Filesystem, dirname(__DIR__).'/lang');
        $chargeur->addJsonPath(dirname(__DIR__).'/lang');
        $conteneur->instance('translator', new Translator($chargeur, 'fr'));
        $conteneur->instance('validator', new ValidationFactory($conteneur->make('translator'), $conteneur));

        $this->capsule = new Capsule($conteneur);
        $this->capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        $this->capsule->setAsGlobal();
        $conteneur->instance('db', $this->capsule->getDatabaseManager());
        $conteneur->instance('db.transactions', new DatabaseTransactionsManager);
        $conteneur->instance('db.schema', $this->capsule->getConnection()->getSchemaBuilder());
        $conteneur->instance('events', new Dispatcher($conteneur));

        $this->droitsMagasin = new DroitsMagasinFaux;
        $conteneur->instance(DroitsMagasin::class, $this->droitsMagasin);

        $this->notificateur = new FauxNotificateur;
        $conteneur->instance(Notificateur::class, $this->notificateur);

        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($conteneur);

        $this->tablesDuNoyau();

        foreach (glob(dirname(__DIR__).'/database/migrations/*.php') ?: [] as $migration) {
            (require $migration)->up();
        }
    }

    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        Container::setInstance(null);

        parent::tearDown();
    }

    protected function langue(string $code): void
    {
        Container::getInstance()->make('translator')->setLocale($code);
    }

    /** Colonnes du noyau (database/migrations/tenant) utiles au bundle. */
    private function tablesDuNoyau(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->boolean('actif')->default(true);
        });

        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('fuseau', 64);
            $table->softDeletes();
        });

        Schema::create('store_user', function (Blueprint $table) {
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('user_id');
            $table->boolean('actif')->default(true);
        });

        Schema::create('role_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('store_id')->nullable();
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('cle');
        });

        DB::table('stores')->insert([['id' => 1, 'nom' => 'Magasin 1', 'fuseau' => 'UTC'], ['id' => 2, 'nom' => 'Magasin 2', 'fuseau' => 'UTC']]);

        foreach ([1 => 'Alice', 2 => 'Bob', 3 => 'Carl', 4 => 'Dora', 5 => 'Eve'] as $id => $nom) {
            DB::table('users')->insert(['id' => $id, 'nom' => $nom]);
        }
    }

    /**
     * Donne des permissions à l'utilisateur, sur un magasin (rôle limité) ou globalement (null) : dans le faux
     * `DroitsMagasin` (droits) et dans les tables de rôles (que lit encore `Detenteurs` pour retrouver les approbateurs).
     */
    protected function donner(int $userId, string|array $cles, ?int $storeId): void
    {
        $this->droitsMagasin->accorder($userId, (array) $cles, $storeId);

        $roleId = (int) DB::table('role_assignments')->max('id') + 1;
        DB::table('role_assignments')->insert(['user_id' => $userId, 'role_id' => $roleId, 'store_id' => $storeId]);

        foreach ((array) $cles as $cle) {
            DB::table('role_permissions')->insert(['role_id' => $roleId, 'cle' => $cle]);
        }
    }

    protected function fuseau(int $storeId, string $fuseau): void
    {
        DB::table('stores')->where('id', $storeId)->update(['fuseau' => $fuseau]);
    }

    /**
     * Insère un rapport directement (état voulu) et renvoie son identifiant.
     *
     * @param  array<string, mixed>  $surcharge
     */
    protected function rapport(array $surcharge = []): int
    {
        return (int) DB::table('daily_report_rapports')->insertGetId([
            'store_id' => 1,
            'author_id' => 2,
            'report_date' => '2099-06-10',
            'sales_cents' => 123456,
            'customer_count' => 40,
            'labor_cost_cents' => 50000,
            'waste_cents' => 1500,
            'status' => 'draft',
            'created_at' => '2099-06-10 08:00:00',
            'updated_at' => '2099-06-10 08:00:00',
            ...$surcharge,
        ]);
    }
}
