<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Service;

use Danilovl\PageAuditBundle\DTO\PageAuditFormField;
use RuntimeException;

readonly class PageAuditFixtureService
{
    private const string PNG_NAME = 'page-audit.png';

    private const string PDF_NAME = 'page-audit.pdf';

    private const string TEXT_NAME = 'page-audit.txt';

    private const int IMAGE_SIZE = 64;

    private const string PDF_CONTENT = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";

    public function path(PageAuditFormField $field, ?string $scenarioPath): string
    {
        if ($scenarioPath !== null) {
            return $scenarioPath;
        }

        $accept = mb_strtolower($field->options[0] ?? '');
        $isPdf = str_contains($accept, 'pdf');
        $isImage = $accept === '' || str_contains($accept, 'image');

        return match (true) {
            $isPdf => $this->write(self::PDF_NAME, self::PDF_CONTENT),
            $isImage => $this->png(),
            default => $this->write(self::TEXT_NAME, 'Page audit')
        };
    }

    private function png(): string
    {
        $path = $this->uniquePath(self::PNG_NAME);
        $image = imagecreatetruecolor(self::IMAGE_SIZE, self::IMAGE_SIZE);
        if ($image === false) {
            throw new RuntimeException('Cannot create the fixture image.');
        }

        $red = random_int(0, 255);
        $green = random_int(0, 255);
        $blue = random_int(0, 255);
        $color = imagecolorallocate($image, $red, $green, $blue);
        if ($color !== false) {
            imagefill($image, 0, 0, $color);
        }

        imagepng($image, $path);

        return $path;
    }

    public function createFile(string $name, string $content): string
    {
        $path = $this->uniquePath($name);
        file_put_contents($path, $content);

        return $path;
    }

    private function write(string $name, string $content): string
    {
        $path = $this->uniquePath($name);
        $suffix = bin2hex(random_bytes(8));
        $fileContent = $content . '%' . $suffix . "\n";
        file_put_contents($path, $fileContent);

        return $path;
    }

    private function uniquePath(string $name): string
    {
        $prefix = bin2hex(random_bytes(6));

        return $this->directory() . '/' . $prefix . '-' . $name;
    }

    private function directory(): string
    {
        $directory = sys_get_temp_dir() . '/page_audit_fixtures';
        if (!is_dir($directory)) {
            mkdir($directory, 0o777, true);
        }

        return $directory;
    }
}
