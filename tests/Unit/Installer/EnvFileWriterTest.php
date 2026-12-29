<?php

namespace Tests\Unit\Installer;

use App\Services\Installer\EnvFileWriter;
use Dotenv\Dotenv;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class EnvFileWriterTest extends TestCase
{
    private string $tmpDir;

    private string $envPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tmpDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'infoshop-envwriter-'.bin2hex(random_bytes(6));
        File::makeDirectory($this->tmpDir, 0755, true);
        $this->envPath = $this->tmpDir.DIRECTORY_SEPARATOR.'.env';

        File::put($this->tmpDir.DIRECTORY_SEPARATOR.'.env.example', "# example\nAPP_NAME=Laravel\nAPP_KEY=\nDB_PASSWORD=\n");
        File::put($this->envPath, "# my comment\nAPP_NAME=Old\nUNRELATED=keep-me\nAPP_KEY=\nDB_PASSWORD=\n");

        config([
            'installer.env_path' => $this->envPath,
            'installer.env_example_path' => $this->tmpDir.DIRECTORY_SEPARATOR.'.env.example',
        ]);
    }

    protected function tearDown(): void
    {
        if (isset($this->tmpDir) && File::isDirectory($this->tmpDir)) {
            File::deleteDirectory($this->tmpDir);
        }

        parent::tearDown();
    }

    public function test_values_with_special_characters_round_trip_through_dotenv(): void
    {
        $writer = app(EnvFileWriter::class);

        $values = [
            'APP_NAME' => 'Shop "Quoted" $HOME \\ path',
            'DB_PASSWORD' => 'p"a$s\\s #1 with spaces',
            'APP_URL' => 'https://example.com/some path?x=1&y=$z',
            'APP_DEBUG' => 'false',
            'EMPTY_VALUE' => '',
        ];

        $writer->setMany($values);

        $parsed = Dotenv::parse(File::get($this->envPath));

        $this->assertSame($values['APP_NAME'], $parsed['APP_NAME']);
        $this->assertSame($values['DB_PASSWORD'], $parsed['DB_PASSWORD']);
        $this->assertSame($values['APP_URL'], $parsed['APP_URL']);
        $this->assertSame('false', $parsed['APP_DEBUG']);
        $this->assertSame('', $parsed['EMPTY_VALUE']);
        $this->assertSame('keep-me', $parsed['UNRELATED']);
        $this->assertStringContainsString('# my comment', File::get($this->envPath));
    }

    public function test_updating_keys_replaces_lines_without_duplicates_and_appends_new_keys(): void
    {
        $writer = app(EnvFileWriter::class);

        $writer->setMany(['APP_NAME' => 'First']);
        $writer->setMany(['APP_NAME' => 'Second', 'NEW_KEY' => 'hello']);

        $content = File::get($this->envPath);
        $parsed = Dotenv::parse($content);

        $this->assertSame('Second', $parsed['APP_NAME']);
        $this->assertSame('hello', $parsed['NEW_KEY']);
        $this->assertSame(1, substr_count($content, 'APP_NAME='));
        $this->assertSame(1, substr_count($content, 'NEW_KEY='));
        $this->assertSame('keep-me', $parsed['UNRELATED']);
    }

    public function test_missing_env_is_created_from_example(): void
    {
        File::delete($this->envPath);
        $writer = app(EnvFileWriter::class);

        $writer->set('DB_DATABASE', 'infoshop');

        $this->assertTrue(File::exists($this->envPath));
        $parsed = Dotenv::parse(File::get($this->envPath));
        $this->assertSame('infoshop', $parsed['DB_DATABASE']);
        $this->assertSame('Laravel', $parsed['APP_NAME']);
        $this->assertStringContainsString('# example', File::get($this->envPath));
    }

    public function test_app_key_is_only_generated_when_truly_empty(): void
    {
        $writer = app(EnvFileWriter::class);

        // Quoted existing key must count as present and never be regenerated.
        $writer->set('APP_KEY', 'base64:existingkey');
        $this->assertTrue($writer->hasNonEmpty('APP_KEY'));
        $this->assertNull($writer->ensureAppKey());
        $this->assertStringContainsString('base64:existingkey', File::get($this->envPath));

        // Empty key gets a fresh valid base64 key.
        $writer->set('APP_KEY', '');
        $this->assertFalse($writer->hasNonEmpty('APP_KEY'));

        $key = $writer->ensureAppKey();
        $this->assertNotNull($key);
        $this->assertStringStartsWith('base64:', $key);
        $parsed = Dotenv::parse(File::get($this->envPath));
        $this->assertSame($key, $parsed['APP_KEY']);

        // Calling again keeps the key unchanged.
        $this->assertNull($writer->ensureAppKey());
        $this->assertSame($key, Dotenv::parse(File::get($this->envPath))['APP_KEY']);
    }
}
