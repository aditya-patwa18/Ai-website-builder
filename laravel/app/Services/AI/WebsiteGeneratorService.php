<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\Log;
use RuntimeException;

class WebsiteGeneratorService
{
    public function __construct(private GeminiClient $client)
    {
    }

    public function generateProject(string $prompt, array $businessContext = [], array $callbacks = []): array
    {
        $grounding = Prompts::buildBusinessGroundingBlock($businessContext);
        $fullPrompt = trim($prompt . ($grounding ? "\n" . $grounding : ''));

        $planSchema = [
            'type' => 'OBJECT',
            'properties' => [
                'files' => [
                    'type' => 'ARRAY',
                    'items' => [
                        'type' => 'OBJECT',
                        'properties' => [
                            'path' => ['type' => 'STRING'],
                            'description' => ['type' => 'STRING'],
                            'exports' => ['type' => 'STRING'],
                            'imports' => [
                                'type' => 'ARRAY',
                                'items' => ['type' => 'STRING'],
                            ],
                        ],
                        'required' => ['path', 'description'],
                    ],
                ],
                'projectName' => ['type' => 'STRING'],
                'projectDescription' => ['type' => 'STRING'],
            ],
            'required' => ['files', 'projectName', 'projectDescription'],
        ];

        $plan = $this->client->generateJson(
            Prompts::FILE_PLAN_SYSTEM,
            "Plan a React website for: {$fullPrompt}",
            $planSchema,
            2
        );

        $planFiles = $plan['files'] ?? [];

        $hasApp = collect($planFiles)->contains(fn ($f) => ($f['path'] ?? '') === '/App.js');
        if (! $hasApp) {
            array_unshift($planFiles, [
                'path' => '/App.js',
                'description' => 'Main application entry point',
                'exports' => 'default App',
                'imports' => ['./styles.css'],
            ]);
        }

        $hasCss = collect($planFiles)->contains(fn ($f) => ($f['path'] ?? '') === '/styles.css');
        if (! $hasCss) {
            $planFiles[] = [
                'path' => '/styles.css',
                'description' => 'Global CSS: Google Font import, keyframe animations, utility classes',
                'exports' => 'none',
                'imports' => [],
            ];
        }

        $plan['files'] = $planFiles;

        if (isset($callbacks['onPlan']) && is_callable($callbacks['onPlan'])) {
            $callbacks['onPlan']($plan);
        }

        $files = [];
        $pendingFiles = $planFiles;
        $maxRetryRounds = 2;

        $fileCodeSchema = [
            'type' => 'OBJECT',
            'properties' => [
                'code' => ['type' => 'STRING'],
            ],
            'required' => ['code'],
        ];

        for ($round = 0; $round <= $maxRetryRounds; $round++) {
            if (empty($pendingFiles)) {
                break;
            }

            $failedFiles = [];
            foreach ($pendingFiles as $file) {
                $path = $file['path'] ?? '';
                if (! str_starts_with($path, '/')) {
                    $path = '/' . $path;
                    $file['path'] = $path;
                }

                try {
                    if (isset($callbacks['onFileStart']) && is_callable($callbacks['onFileStart'])) {
                        $callbacks['onFileStart']($path);
                    }

                    $system = Prompts::buildFileCodeSystem($planFiles, $files);
                    $userMsg = "Project: {$fullPrompt}\n\nWrite the complete code for: {$path}\nPurpose: " . ($file['description'] ?? '');

                    $result = $this->client->generateJson($system, $userMsg, $fileCodeSchema, 2);
                    $code = ContentNormalizer::normalize($result['code'] ?? '');

                    if (trim($code) === '') {
                        throw new RuntimeException('Generated code is empty after normalization');
                    }

                    $validation = CodeValidator::validateAndFixCode($code, $path, ['allPlannedFiles' => $planFiles]);
                    $code = $validation['code'];

                    if (! empty($validation['warnings'])) {
                        Log::info("[Validator] Adjustments for {$path}", $validation['warnings']);
                    }

                    $files[$path] = $code;

                    if (isset($callbacks['onFileComplete']) && is_callable($callbacks['onFileComplete'])) {
                        $callbacks['onFileComplete']($path, $code);
                    }
                } catch (\Throwable $e) {
                    Log::warning("[AI] File {$path} failed in round {$round}: {$e->getMessage()}");
                    $failedFiles[] = $file;
                }
            }

            $pendingFiles = $failedFiles;
        }

        if (! isset($files['/App.js'])) {
            throw new RuntimeException('AI did not generate /App.js entry point');
        }

        return [
            'files' => $files,
            'description' => $plan['projectDescription'] ?? ($plan['projectName'] ?? 'Generated Project'),
        ];
    }

    public function reviseProject(
        string $prompt,
        array $manifest,
        array $relevantFiles,
        array $recentMessages = [],
        array $businessContext = []
    ): array {
        $contextParts = [];

        $contextParts[] = '## Current Project Files (manifest)';
        $contextParts[] = '```';
        foreach ($manifest as $f) {
            $contextParts[] = "{$f['path']} ({$f['hash']}, {$f['size']}B)";
        }
        $contextParts[] = '```';

        if (! empty($relevantFiles)) {
            $contextParts[] = "\n## File Contents (for reference)";
            foreach ($relevantFiles as $path => $content) {
                $contextParts[] = "\n### {$path}\n```\n{$content}\n```";
            }
        }

        if (! empty($recentMessages)) {
            $contextParts[] = "\n## Recent Conversation";
            foreach (array_slice($recentMessages, -3) as $msg) {
                $contextParts[] = "{$msg['role']}: {$msg['content']}";
            }
        }

        $grounding = Prompts::buildBusinessGroundingBlock($businessContext);
        if ($grounding !== '') {
            $contextParts[] = $grounding;
        }

        $contextParts[] = "\n## Revision Request\n{$prompt}";

        $revisionSchema = [
            'type' => 'OBJECT',
            'properties' => [
                'operations' => [
                    'type' => 'ARRAY',
                    'items' => [
                        'type' => 'OBJECT',
                        'properties' => [
                            'op' => ['type' => 'STRING'],
                            'path' => ['type' => 'STRING'],
                            'content' => ['type' => 'STRING'],
                            'search' => ['type' => 'STRING'],
                            'replace' => ['type' => 'STRING'],
                        ],
                        'required' => ['op', 'path'],
                    ],
                ],
                'description' => ['type' => 'STRING'],
            ],
            'required' => ['operations', 'description'],
        ];

        $rawParsed = $this->client->generateJson(
            Prompts::REVISE_SYSTEM,
            implode("\n", $contextParts),
            $revisionSchema,
            2
        );

        $operations = $rawParsed['operations'] ?? [];
        if (is_array($operations)) {
            foreach ($operations as &$op) {
                if (! is_array($op)) {
                    continue;
                }

                $opStr = strtolower(trim((string) ($op['op'] ?? '')));
                if (in_array($opStr, ['create', 'add', 'new'], true)) {
                    $op['op'] = 'create';
                } elseif (in_array($opStr, ['update', 'edit', 'modify', 'patch'], true)) {
                    $op['op'] = 'update';
                } elseif (in_array($opStr, ['delete', 'remove', 'del', 'rm'], true)) {
                    $op['op'] = 'delete';
                }

                if (! empty($op['path']) && ! str_starts_with($op['path'], '/')) {
                    $op['path'] = '/' . $op['path'];
                }

                if (! empty($op['content'])) {
                    $op['content'] = ContentNormalizer::normalize($op['content']);
                }
                if (! empty($op['search'])) {
                    $op['search'] = ContentNormalizer::normalize($op['search']);
                }
                if (isset($op['replace']) && $op['replace'] !== null) {
                    $op['replace'] = ContentNormalizer::normalize($op['replace']);
                }

                if ($op['op'] === 'create' && ! empty($op['content'])) {
                    $val = CodeValidator::validateRevisionContent($op['content'], $op['path'], 'create');
                    $op['content'] = $val['content'];
                } elseif ($op['op'] === 'update' && isset($op['replace'])) {
                    $val = CodeValidator::validateRevisionContent($op['replace'], $op['path'], 'update');
                    $op['replace'] = $val['content'];
                }
            }
            unset($op);
        }

        return [
            'operations' => $operations,
            'description' => $rawParsed['description'] ?? 'Applied revisions',
        ];
    }
}
