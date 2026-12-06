<?php

namespace Tests\Feature;

use App\Models\FileAsset;
use App\Services\FileAssetService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use Illuminate\Support\Facades\Log;
use Mockery;
use RuntimeException;

class FileAssetServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
        ]);

        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');


        Schema::connection('sqlite')->create(
            'file_assets',
            function (Blueprint $table) {
                $table->char('id', 36)->primary();
                $table->string('storage_key')->unique();
                $table->text('original_name');
                $table->string('mime_type');
                $table->bigInteger('size_bytes');
                $table->string('sha256_hex')->nullable();
                $table->dateTime('created_at')->nullable();
            }
        );
    }


    protected function tearDown(): void
    {
        Schema::connection('sqlite')
            ->dropIfExists('file_assets');

        parent::tearDown();
    }


    public function test_file_asset_can_be_stored(): void
    {
        Storage::fake('local');


        $file = UploadedFile::fake()
            ->image('teacher.jpg');


        $service = app(FileAssetService::class);


        $asset = $service->store(
            $file,
            'teacher-photos'
        );


        $this->assertDatabaseHas(
            'file_assets',
            [
                'id' => $asset->id,
                'original_name' => 'teacher.jpg',
                'mime_type' => 'image/webp',
            ]
        );


        Storage::disk('local')
            ->assertExists(
                $asset->storage_key
            );
        $bytes = Storage::disk('local')->get($asset->storage_key);
        $this->assertStringEndsWith('.webp', $asset->storage_key);
        $this->assertSame(IMAGETYPE_WEBP, getimagesizefromstring($bytes)[2]);
        $this->assertSame(strlen($bytes), $asset->size_bytes);
        $this->assertSame(hash('sha256', $bytes), $asset->sha256_hex);
    }

    public function test_png_transparency_is_preserved_and_webp_is_not_encoded_twice(): void
    {
        Storage::fake('local');
        $image = imagecreatetruecolor(20, 12);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 20, 50, 80, 127));
        ob_start();
        imagepng($image);
        $png = ob_get_clean();

        $service = app(FileAssetService::class);
        $first = $service->store(UploadedFile::fake()->createWithContent('sign.png', $png), 'report-signatures');
        $webp = Storage::disk('local')->get($first->storage_key);
        $converted = imagecreatefromstring($webp);
        $this->assertSame([20, 12], [imagesx($converted), imagesy($converted)]);
        $this->assertSame(127, (imagecolorat($converted, 0, 0) >> 24) & 127);
        $second = $service->store(UploadedFile::fake()->createWithContent('sign.webp', $webp), 'teacher-photos');
        $this->assertSame($webp, Storage::disk('local')->get($second->storage_key));
    }

    public function test_non_image_files_keep_their_bytes_and_format(): void
    {
        Storage::fake('local');
        $pdf = "%PDF-1.4\n%%EOF\n";
        $asset = app(FileAssetService::class)->store(UploadedFile::fake()->createWithContent('report.pdf', $pdf), 'reports');

        $this->assertStringEndsWith('.pdf', $asset->storage_key);
        $this->assertSame('application/pdf', $asset->mime_type);
        $this->assertSame($pdf, Storage::disk('local')->get($asset->storage_key));
    }

    public function test_supported_gif_and_bmp_photos_are_saved_as_webp(): void
    {
        Storage::fake('local');
        $image = imagecreatetruecolor(25, 15);
        foreach (['gif' => 'imagegif', 'bmp' => 'imagebmp'] as $format => $encode) {
            ob_start();
            $encode($image);
            $bytes = ob_get_clean();
            $asset = app(FileAssetService::class)->store(UploadedFile::fake()->createWithContent('photo.'.$format, $bytes), 'student-photos');
            $stored = Storage::disk('local')->get($asset->storage_key);

            $this->assertSame('image/webp', $asset->mime_type);
            $this->assertSame([25, 15, IMAGETYPE_WEBP], array_slice(getimagesizefromstring($stored), 0, 3));
        }
    }
    public function test_file_asset_can_be_deleted(): void
    {
        Storage::fake('local');


        $file = UploadedFile::fake()
            ->image('teacher.jpg');


        $service = app(FileAssetService::class);


        $asset = $service->store(
            $file,
            'teacher-photos'
        );


        Storage::disk('local')
            ->assertExists($asset->storage_key);


        $service->delete($asset);


        Storage::disk('local')
            ->assertMissing($asset->storage_key);


        $this->assertDatabaseMissing(
            'file_assets',
            [
                'id' => $asset->id,
            ]
        );
    }

    public function test_metadata_is_preserved_when_physical_file_deletion_fails(): void
    {
        Storage::fake('local');

        $file = UploadedFile::fake()->image('teacher.jpg');

        $service = app(FileAssetService::class);

        $asset = $service->store($file, 'teacher-photos');

        $storageKey = $asset->storage_key;

        Storage::disk('local')->assertExists($storageKey);

        $disk = Mockery::mock(
            Storage::disk('local')
        );

        $disk->shouldReceive('exists')
            ->with($storageKey)
            ->once()
            ->andReturn(true);

        $disk->shouldReceive('delete')
            ->with($storageKey)
            ->once()
            ->andReturn(false);

        $disk->shouldReceive('exists')
            ->with($storageKey)
            ->once()
            ->andReturn(true);

        Storage::shouldReceive('disk')
            ->with('local')
            ->andReturn($disk);

        try {
            $service->delete($asset);
            $this->fail('Seharusnya penghapusan file menghasilkan exception.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                'File fisik gagal dihapus: ' . $storageKey,
                $exception->getMessage()
            );
        }

        $this->assertDatabaseHas('file_assets', [
            'id' => $asset->id,
            'storage_key' => $storageKey,
        ]);
    }
}
