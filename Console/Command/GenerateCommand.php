<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Console\Command;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Venbhas\ImageOptimiser\Model\Config;
use Venbhas\ImageOptimiser\Model\Queue\Publisher;

/**
 * Bulk/retroactive variant generation via CLI.
 *
 * Scans pub/media/ for JPEG, PNG, WebP, and AVIF images. Each image is queued
 * unless all expected format/size variants already exist on disk (or --force is given).
 *
 * Usage: bin/magento venbhas:imageoptimiser:generate [--force] [--path=<relative>]
 */
class GenerateCommand extends Command
{
    private const OPTION_FORCE = 'force';
    private const OPTION_PATH  = 'path';

    private const ELIGIBLE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'avif'];

    private const MIME_MAP = [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'webp' => 'image/webp',
        'avif' => 'image/avif',
    ];

    public function __construct(
        private readonly Config $config,
        private readonly Publisher $publisher,
        private readonly Filesystem $filesystem,
        ?string $name = null
    ) {
        parent::__construct($name);
    }

    /**
     * Configure command name, description, and options.
     *
     * @return void
     */
    protected function configure(): void
    {
        $this->setName('venbhas:imageoptimiser:generate')
            ->setDescription('Generate format and size variants for uploaded images')
            ->addOption(self::OPTION_FORCE, null, InputOption::VALUE_NONE, 'Re-queue even when all variants exist')
            ->addOption(
                self::OPTION_PATH,
                null,
                InputOption::VALUE_OPTIONAL,
                'Limit to a specific sub-path relative to pub/media/'
            );
    }

    /**
     * Execute the bulk generation command.
     *
     * @param InputInterface  $input
     * @param OutputInterface $output
     * @return int
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->config->isEnabled()) {
            $output->writeln('<error>Venbhas ImageOptimiser is disabled in configuration.</error>');
            return self::FAILURE;
        }

        $force    = (bool) $input->getOption(self::OPTION_FORCE);
        $subPath  = (string) ($input->getOption(self::OPTION_PATH) ?? '');
        $mediaDir = $this->filesystem->getDirectoryRead(DirectoryList::MEDIA);

        if ($subPath !== '' && !$mediaDir->isExist($subPath)) {
            $output->writeln('<error>Path does not exist: ' . $mediaDir->getAbsolutePath($subPath) . '</error>');
            return self::FAILURE;
        }

        $baseAbsDir   = $mediaDir->getAbsolutePath($subPath);
        $mediaAbsPath = rtrim($mediaDir->getAbsolutePath(), '/');
        $queued       = 0;
        $skipped      = 0;
        $errors       = 0;

        foreach ($this->scanImages($baseAbsDir) as $absFile) {
            $relPath  = ltrim(str_replace($mediaAbsPath, '', $absFile), '/');
            $ext      = strtolower(pathinfo($absFile, PATHINFO_EXTENSION));
            $mimeType = self::MIME_MAP[$ext] ?? 'image/jpeg';

            if (!$force && $this->publisher->allVariantsPresent($relPath, $mimeType)) {
                $skipped++;
                continue;
            }

            try {
                $this->publisher->publish($relPath, $absFile);
                $queued++;
            } catch (\Throwable $e) {
                $output->writeln('<error>Failed to queue ' . $relPath . ': ' . $e->getMessage() . '</error>');
                $errors++;
            }
        }

        $output->writeln(sprintf(
            'Done. Queued: %d  |  Skipped (all variants present): %d  |  Errors: %d',
            $queued,
            $skipped,
            $errors
        ));

        return $errors > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Lazily yield absolute paths to eligible image files under the given directory.
     *
     * Skips files whose name already looks like a generated variant (contains an underscore
     * followed by digits immediately before the extension, e.g. image_240.webp).
     *
     * @param string $baseDir Absolute path to the scan root
     * @return \Generator<string>
     */
    private function scanImages(string $baseDir): \Generator
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($baseDir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($iterator as $file) {
            /** @var \SplFileInfo $file */
            if (!$file->isFile()) {
                continue;
            }

            $ext = strtolower($file->getExtension());
            if (!in_array($ext, self::ELIGIBLE_EXTENSIONS, true)) {
                continue;
            }

            // Skip files that are themselves generated variants (e.g. image_240.webp).
            if (preg_match('/_\d+\.[^.]+$/', $file->getFilename())) {
                continue;
            }

            yield $file->getPathname();
        }
    }
}
