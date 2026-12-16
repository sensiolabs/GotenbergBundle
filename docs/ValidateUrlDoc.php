#!/usr/bin/env php
<?php

use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\ProgressIndicator;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\RetryableHttpClient;

require_once \dirname(__DIR__).'/vendor/autoload.php';

class ValidateUrlDoc
{
    private const AVAILABLE_EXTENSIONS = ['php', 'md'];

    private const ROOT_DIR = __DIR__.'/..';

    /** Relative to ROOT_DIR, like the files given on the command line. */
    private const DIR_AND_FILES_TO_CHECK = [
        'src/Builder/Pdf',
        'src/Builder/Screenshot',
        'src/Builder/Behaviors',
        'docs',
        'README.md',
        'src/DependencyInjection/Configuration.php',
    ];

    /**
     * @param list<string> $files relative to the project root; all the watched files when empty
     */
    public function validate(OutputInterface $output, SymfonyStyle $io, array $files = []): int
    {
        $paths = [] === $files ? self::DIR_AND_FILES_TO_CHECK : array_filter($files, $this->isWatched(...));
        if ([] === $paths) {
            $io->success('None of the given files is checked for external links.');

            return Command::SUCCESS;
        }

        $progressBar = new ProgressIndicator($output);
        $progressBar->start('Processing...');

        $urls = [];
        foreach ($this->getFiles($paths) as $file) {
            array_push($urls, ...$this->extractUrls($file));
        }

        // Fetch each page once, whatever the number of anchors pointing to it.
        $urlsByPage = [];
        foreach (array_unique($urls) as $url) {
            $urlsByPage[strtok($url, '#')][] = $url;
        }

        // Retries transient errors (429, 5xx) instead of failing the whole check.
        $client = new RetryableHttpClient(HttpClient::create());
        $allResponses = [];
        foreach ($urlsByPage as $page => $pageUrls) {
            $allResponses[] = $client->request('GET', $page, ['user_data' => $pageUrls]);
        }

        $failedUrls = [];
        foreach ($allResponses as $response) {
            $pageUrls = $response->getInfo('user_data');
            try {
                $statusCode = $response->getStatusCode();
                if (200 !== $statusCode) {
                    foreach ($pageUrls as $url) {
                        $failedUrls[$url] = "HTTP {$statusCode} error for: {$url}";
                    }

                    continue;
                }

                $content = $response->getContent();
                foreach ($pageUrls as $url) {
                    $checkError = $this->checkContentResponse($url, $content);
                    if (\is_string($checkError)) {
                        $failedUrls[$url] = $checkError;
                    }
                }
            } catch (Throwable $e) {
                foreach ($pageUrls as $url) {
                    $failedUrls[$url] = "Error for {$url}: {$e->getMessage()}";
                }
            } finally {
                $progressBar->advance();
            }
        }

        $progressBar->finish('Finished');
        $failedUrls = array_unique($failedUrls);

        if (\count($failedUrls) > 0) {
            $io->error('Some external links are invalid:');
            $io->listing($failedUrls);

            return Command::FAILURE;
        }

        $io->success('All external links are valid.');

        return Command::SUCCESS;
    }

    private function isWatched(string $file): bool
    {
        if (!\in_array(pathinfo($file, \PATHINFO_EXTENSION), self::AVAILABLE_EXTENSIONS, true)) {
            return false;
        }

        foreach (self::DIR_AND_FILES_TO_CHECK as $watched) {
            if ($file === $watched || str_starts_with($file, $watched.'/')) {
                return true;
            }
        }

        return false;
    }

    private function getFiles(array $paths): Generator
    {
        foreach ($paths as $path) {
            $path = self::ROOT_DIR.'/'.$path;
            if (is_file($path)) {
                $splInfo = new SplFileInfo($path);
                if (!\in_array($splInfo->getExtension(), self::AVAILABLE_EXTENSIONS, true)) {
                    throw new RuntimeException(\sprintf('File "%s" with "%s" extension is not allowed.', $splInfo->getFilename(), $splInfo->getExtension()));
                }

                yield $splInfo;
                continue;
            }

            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path));
            foreach ($iterator as $file) {
                if ($file->isFile() && \in_array(pathinfo($file, \PATHINFO_EXTENSION), self::AVAILABLE_EXTENSIONS, true)) {
                    yield $file;
                }
            }
        }
    }

    private function extractUrls(SplFileInfo $file): array
    {
        $content = file_get_contents($file->getPathname());

        // https://regex101.com/r/t5uiUp/1
        // https://regex101.com/r/p62cij/1
        match ($file->getExtension()) {
            'php' => preg_match_all('/(?:@see\s+|->info\([^)]*)(https?:\/\/[^\s\'")]+)(?:[^)]*\))?/', $content, $matches),
            'md' => preg_match_all('/\[[^\]]+\]\((https?:\/\/[^\s\*)]+)\)/', $content, $matches),
        };

        return $matches[1] ?? [];
    }

    private function checkContentResponse(string $url, string $content): string|null
    {
        $crawler = new Crawler($content);
        $parsedUrl = parse_url($url);

        if (\array_key_exists('fragment', $parsedUrl)) {
            $fragment = $parsedUrl['fragment'];
            // An attribute selector, as "#section-7.6.1" is not a valid CSS id selector.
            if ($crawler->filter('[id="'.$fragment.'"]')->count() > 0 || $crawler->filter('a[name="'.$fragment.'"]')->count() > 0) {
                return null;
            }

            return \sprintf('Cannot find anchor "%s" for "%s", remove or update the link in the PHPdoc', $fragment, $url);
        }

        return null;
    }
}

$application = new Application();
$application->register('check')
    ->addArgument('files', InputArgument::IS_ARRAY | InputArgument::OPTIONAL, 'Only check these files, relative to the project root (e.g. "README.md"). All the watched files when omitted.')
    ->setCode(static function (InputInterface $input, OutputInterface $output, SymfonyStyle $io) {
        return (new ValidateUrlDoc())->validate($output, $io, $input->getArgument('files'));
    })
;

// Single command: the arguments are file names, not a command name.
$application->setDefaultCommand('check', true);
$application->run();
