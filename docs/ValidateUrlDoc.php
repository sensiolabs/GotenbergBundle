#!/usr/bin/env php
<?php

use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\ProgressIndicator;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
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

    /** Relative to ROOT_DIR, so the same list can be read from git. */
    private const DIR_AND_FILES_TO_CHECK = [
        'src/Builder/Pdf',
        'src/Builder/Screenshot',
        'src/Builder/Behaviors',
        'docs',
        'README.md',
        'src/DependencyInjection/Configuration.php',
    ];

    public function validate(OutputInterface $output, SymfonyStyle $io, string|null $diffBase = null): int
    {
        $urls = [];
        $files = $this->getFiles(self::DIR_AND_FILES_TO_CHECK);
        foreach ($files as $file) {
            array_push($urls, ...$this->extractUrls($file->getExtension(), file_get_contents($file->getPathname())));
        }

        if (null !== $diffBase) {
            $urls = array_diff($urls, $this->extractBaseUrls($diffBase));
            if ([] === $urls) {
                $io->success(\sprintf('No external link added since "%s".', $diffBase));

                return Command::SUCCESS;
            }
        }

        $progressBar = new ProgressIndicator($output);
        $progressBar->start('Processing...');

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

    /**
     * URLs found in the watched files at the merge base of $diffBase and HEAD.
     */
    private function extractBaseUrls(string $diffBase): array
    {
        $mergeBase = trim($this->git('merge-base', $diffBase, 'HEAD'));

        $urls = [];
        $paths = explode("\n", trim($this->git('ls-tree', '-r', '--name-only', $mergeBase, '--', ...self::DIR_AND_FILES_TO_CHECK)));
        foreach ($paths as $path) {
            $extension = pathinfo($path, \PATHINFO_EXTENSION);
            if (\in_array($extension, self::AVAILABLE_EXTENSIONS, true)) {
                array_push($urls, ...$this->extractUrls($extension, $this->git('show', "{$mergeBase}:{$path}")));
            }
        }

        return $urls;
    }

    private function git(string ...$arguments): string
    {
        $process = proc_open(['git', '-C', self::ROOT_DIR, ...$arguments], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        if (0 !== proc_close($process)) {
            throw new RuntimeException(\sprintf('"git %s" failed: %s', implode(' ', $arguments), trim($stderr)));
        }

        return $stdout;
    }

    private function extractUrls(string $extension, string $content): array
    {
        // https://regex101.com/r/t5uiUp/1
        // https://regex101.com/r/p62cij/1
        match ($extension) {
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
    ->addOption('diff-base', null, InputOption::VALUE_REQUIRED, 'Only check the links added since the merge base of this ref and HEAD, e.g. "origin/1.x".')
    ->setCode(static function (InputInterface $input, OutputInterface $output, SymfonyStyle $io) {
        return (new ValidateUrlDoc())->validate($output, $io, $input->getOption('diff-base'));
    })
;

$application->setDefaultCommand('check');
$application->run();
