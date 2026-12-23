<?php

namespace CSeidl\EmailComposer\Tests;

use BezhanSalleh\LanguageSwitch\LanguageSwitchServiceProvider;
use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use CSeidl\EmailComposer\EmailComposer;
use CSeidl\EmailComposer\EmailComposerServiceProvider;
use CSeidl\EmailComposer\Tests\Fixtures\User;
use Filament\Actions\ActionsServiceProvider;
use Filament\FilamentServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Filament\Widgets\WidgetsServiceProvider;
use Illuminate\Database\Eloquent\Factories\Factory;
use LaraZeus\SpatieTranslatable\SpatieTranslatableServiceProvider;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

use function Orchestra\Testbench\default_migration_path;

class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        // Parallel workers that share services.php race to write it on a cold
        // cache, and Windows refuses the rename.
        $_SERVER['APP_SERVICES_CACHE'] = 'bootstrap/cache/services-'.(getenv('TEST_TOKEN') ?: '0').'.php';

        parent::setUp();

        Factory::guessFactoryNamesUsing(
            fn (string $modelName) => 'CSeidl\\EmailComposer\\Database\\Factories\\'.class_basename($modelName).'Factory'
        );

        $migrations = array_map(
            fn (string $migration) => include __DIR__."/../database/migrations/{$migration}.php.stub",
            EmailComposerServiceProvider::MIGRATIONS,
        );

        // Testbench rolls back users, which these tables reference.
        $this->beforeApplicationDestroyed(function () use ($migrations) {
            foreach (array_reverse($migrations) as $migration) {
                $migration->down();
            }
        });

        $this->loadLaravelMigrations();
        $this->loadMigrationsFrom(default_migration_path('notifications'));

        foreach ($migrations as $migration) {
            $migration->up();
        }

        // Allows every ability. To test denial, flush this or register a narrower resolver.
        EmailComposer::resolveAbilityUsing(fn () => true);

        $this->actingAs(User::factory()->create());
    }

    protected function getPackageProviders($app)
    {
        return [
            EmailComposerServiceProvider::class,
            FilamentServiceProvider::class,
            BladeIconsServiceProvider::class,
            BladeHeroiconsServiceProvider::class,
            ActionsServiceProvider::class,
            FormsServiceProvider::class,
            NotificationsServiceProvider::class,
            SchemasServiceProvider::class,
            SupportServiceProvider::class,
            LivewireServiceProvider::class,
            TablesServiceProvider::class,
            WidgetsServiceProvider::class,
            LanguageSwitchServiceProvider::class,
            SpatieTranslatableServiceProvider::class,
            TestPanelProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app)
    {
        $dir = sys_get_temp_dir().'/email-composer-tests-'.(getenv('TEST_TOKEN') ?: '0');
        $app->useDatabasePath($dir);
        $app->useConfigPath($dir.'/config');
        config()->set('view.compiled', $dir.'/views');
        config()->set('database.default', 'testing');
        config()->set('database.connections.testing', $this->databaseConnection());
        config()->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        config()->set('auth.providers.users.model', User::class);
        config()->set('email-composer.locales', ['en', 'es']);
        config()->set('email-composer.storage.disk', 'local');
        config()->set('queue.default', 'sync');
        config()->set('queue.batching.database', 'testing');
    }

    /**
     * In-memory SQLite, or the server named by EMAIL_COMPOSER_TEST_DB with one
     * database per parallel worker.
     *
     * @return array<string, mixed>
     */
    protected function databaseConnection(): array
    {
        $driver = getenv('EMAIL_COMPOSER_TEST_DB') ?: 'sqlite';

        if ($driver === 'sqlite') {
            return [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ];
        }

        return [
            'driver' => $driver,
            'host' => getenv('EMAIL_COMPOSER_TEST_DB_HOST') ?: '127.0.0.1',
            'database' => 'test_'.(getenv('TEST_TOKEN') ?: '1'),
            'username' => 'root',
            'password' => 'root',
            'prefix' => '',
        ];
    }
}
