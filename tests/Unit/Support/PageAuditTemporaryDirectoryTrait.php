<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Support;

use Symfony\Component\Filesystem\Filesystem;

trait PageAuditTemporaryDirectoryTrait
{
    private ?string $temporaryDirectory = null;

    private function createTemporaryDirectory(): string
    {
        $directory = sys_get_temp_dir() . '/page_audit_unit_' . bin2hex(random_bytes(6));
        $filesystem = new Filesystem;
        $filesystem->mkdir($directory);
        $this->temporaryDirectory = $directory;

        return $directory;
    }

    private function removeTemporaryDirectory(): void
    {
        if ($this->temporaryDirectory === null) {
            return;
        }

        $filesystem = new Filesystem;
        $filesystem->remove($this->temporaryDirectory);
        $this->temporaryDirectory = null;
    }

    private function writeTemporaryFile(string $relativePath, string $content): string
    {
        $directory = $this->temporaryDirectory ?? $this->createTemporaryDirectory();
        $path = $directory . '/' . $relativePath;
        $filesystem = new Filesystem;
        $filesystem->dumpFile($path, $content);

        return $path;
    }
}
