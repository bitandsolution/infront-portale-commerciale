<?php

use App\Domain\Files\Exceptions\InvalidFile;
use App\Domain\Files\Services\FileDerivatives;
use App\Enums\FileDerivativeKind;
use App\Enums\FilePurpose;
use App\Enums\FileType;
use App\Enums\Role;
use App\Models\Slide;
use App\Models\StoredFile;
use App\Models\StoredFileDerivative;
use App\Models\User;
use App\Support\Files\SampleFiles;
use Database\Seeders\SystemDataSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/*
| JPEG q85 of the slides for the PDF (D-310; slice F7, PR F7-05b): the PNG of a slide becomes a JPEG
| at quality 85 and 1920×1080 once, kept in stored_file_derivatives with the kind "jpeg_q85", and
| every following document reuses it. The use in the document is tested in DocumentGenerationTest.
*/

beforeEach(function () {
    Storage::fake(StoredFile::DISK);
});

/** A PNG of 1920×1080 with a transparent left half and a red right half. */
function sjpTransparentPng(): string
{
    $image = imagecreatetruecolor(1920, 1080);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
    imagefilledrectangle($image, 960, 0, 1919, 1079, (int) imagecolorallocate($image, 200, 0, 0));
    ob_start();
    imagepng($image);

    return (string) ob_get_clean();
}

it('D-310: the PNG of a slide becomes a JPEG q85 of 1920×1080, made once and reused', function () {
    $original = storeTestFile(FilePurpose::SlideImage, null, SampleFiles::png(1920, 1080), 'slide.png');

    $jpeg = app(FileDerivatives::class)->slideJpeg($original);
    $again = app(FileDerivatives::class)->slideJpeg($original->refresh());
    $derivative = StoredFileDerivative::query()->sole();

    expect($again->id)->toBe($jpeg->id)
        ->and($derivative->original_file_id)->toBe($original->id)
        ->and($derivative->kind)->toBe(FileDerivativeKind::JpegQ85)
        ->and($derivative->derivative_file_id)->toBe($jpeg->id)
        ->and($jpeg->purpose)->toBe(FilePurpose::SlideJpeg)
        ->and($jpeg->type())->toBe(FileType::Jpeg)
        ->and([$jpeg->width, $jpeg->height])->toBe([1920, 1080])
        ->and(FileDerivativeKind::JpegQ85->quality())->toBe(85)
        ->and(StoredFile::query()->count())->toBe(2);
});

it('D-310: transparent areas of the PNG become white, as on a printed page', function () {
    $original = storeTestFile(FilePurpose::SlideImage, null, sjpTransparentPng(), 'slide.png');

    $jpeg = app(FileDerivatives::class)->slideJpeg($original);
    $image = imagecreatefromstring((string) Storage::disk(StoredFile::DISK)->get($jpeg->path));
    assert($image instanceof GdImage);
    $left = imagecolorsforindex($image, imagecolorat($image, 100, 500));
    $right = imagecolorsforindex($image, imagecolorat($image, 1800, 500));

    expect($left['red'])->toBeGreaterThan(245)->and($left['green'])->toBeGreaterThan(245)->and($left['blue'])->toBeGreaterThan(245)
        ->and($right['red'])->toBeGreaterThan(180)->and($right['green'])->toBeLessThan(30);
});

it('D-310: a JPEG image is used as it is, nothing is derived', function () {
    $original = storeTestFile(FilePurpose::FieldPhoto, null, SampleFiles::jpeg(1920, 1080), 'campo.jpg');

    expect(app(FileDerivatives::class)->slideJpeg($original)->id)->toBe($original->id)
        ->and(StoredFileDerivative::query()->count())->toBe(0);
});

it('D-310: the JPEG q85 is stored as made, without a second compression; uploaded images are still re-encoded', function () {
    $jpeg = SampleFiles::jpeg(1920, 1080);

    $slideJpeg = storeTestFile(FilePurpose::SlideJpeg, null, $jpeg, 'slide.jpg');
    $photo = storeTestFile(FilePurpose::FieldPhoto, null, $jpeg, 'campo.jpg');

    expect(Storage::disk(StoredFile::DISK)->get($slideJpeg->path))->toBe($jpeg)
        ->and($slideJpeg->sha256)->toBe(hash('sha256', $jpeg))
        ->and(Storage::disk(StoredFile::DISK)->get($photo->path))->not->toBe($jpeg)
        ->and(FilePurpose::SlideJpeg->reencodes())->toBeFalse()
        ->and(FilePurpose::FieldPhoto->reencodes())->toBeTrue();
});

it('D-310: the JPEG q85 is a JPEG: a PNG with that purpose is refused', function () {
    expect(fn () => storeTestFile(FilePurpose::SlideJpeg, null, SampleFiles::png(1920, 1080), 'slide.png'))
        ->toThrow(InvalidFile::class);
});

it('D-310: who sees the image of the slide sees its JPEG q85; the derivatives stay insert-only', function () {
    $this->seed(SystemDataSeeder::class);
    $slide = Slide::factory()->create(['is_active' => true]);
    $jpeg = app(FileDerivatives::class)->slideJpeg(StoredFile::query()->findOrFail($slide->image_file_id));
    $agent = User::factory()->agent()->create();
    $manager = User::factory()->manager()->create();

    expect($agent->can('view', $jpeg))->toBeTrue()
        ->and($manager->can('view', $jpeg))->toBeTrue()
        ->and($agent->role)->toBe(Role::Agent);

    $slide->update(['is_active' => false]);

    expect($agent->can('view', $jpeg))->toBeFalse()
        ->and($manager->can('view', $jpeg))->toBeTrue()
        ->and(fn () => DB::table('stored_file_derivatives')->update(['kind' => 'thumbnail']))->toThrow(QueryException::class)
        ->and(fn () => DB::table('stored_file_derivatives')->delete())->toThrow(QueryException::class)
        ->and(fn () => DB::table('stored_file_derivatives')->insert([
            'original_file_id' => $slide->image_file_id,
            'kind' => 'jpeg_q70',
            'derivative_file_id' => $jpeg->id,
            'created_at' => now(),
        ]))->toThrow(QueryException::class);
});
