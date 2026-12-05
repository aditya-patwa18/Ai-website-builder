<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Services\AI\DiffService;
use App\Services\AI\WebsiteGeneratorService;
use App\Services\Business\BusinessResearchService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class GenerateProjectCommand extends Command
{
    protected $signature = 'project:generate {projectId} {--skip-research}';
    protected $description = 'Research business sources and generate website files in the background';

    public function handle(
        BusinessResearchService $researchService,
        WebsiteGeneratorService $generatorService
    ): int {
        $projectId = $this->argument('projectId');
        $project = Project::find($projectId);

        if (! $project) {
            $this->error("Project {$projectId} not found.");
            return self::FAILURE;
        }

        try {
            $businessContext = $project->business_context ?? [];

            if (! $this->option('skip-research') && ! empty($project->business_inputs)) {
                $project->status = 'researching';
                $project->appendMessage('assistant', 'Reading your uploaded files, links, and searching the web for verified business facts...');
                $project->save();

                $businessContext = $researchService->research($project);
                $project->business_context = $businessContext;

                if (! empty($businessContext['blockedSources'])) {
                    $blockedNames = implode(', ', array_map(fn ($b) => $b['label'], $businessContext['blockedSources']));
                    $project->appendMessage(
                        'assistant',
                        "Note: Automated access was blocked by: {$blockedNames}. I did not invent any details from those pages."
                    );
                }

                if (! empty($businessContext['needsClarification'])) {
                    $reasons = [];
                    if (! empty($businessContext['disambiguation'])) {
                        $reasons[] = count($businessContext['disambiguation']) . ' businesses with a matching name were found';
                    }
                    if (! empty($businessContext['conflicts'])) {
                        $fields = implode(', ', array_map(fn ($c) => $c['label'], $businessContext['conflicts']));
                        $reasons[] = "conflicting values were found for: {$fields}";
                    }

                    $project->status = 'needs_clarification';
                    $project->appendMessage(
                        'assistant',
                        'Before generating your website, I need your confirmation because ' . implode(' and ', $reasons) . '. Please resolve the items in the Clarification panel.'
                    );
                    $project->save();
                    return self::SUCCESS;
                }

                if (! empty($businessContext['pendingQuestions'])) {
                    $project->appendMessage(
                        'assistant',
                        implode("\n", $businessContext['pendingQuestions'])
                    );
                }

                $project->save();
            }

            $result = $generatorService->generateProject(
                (string) $project->description,
                $businessContext,
                [
                    'onPlan' => function (array $plan) use ($projectId) {
                        $p = Project::find($projectId);
                        if (! $p) {
                            return;
                        }
                        $files = $plan['files'] ?? [];
                        $fileList = implode("\n", array_map(fn ($f) => "- `{$f['path']}`: {$f['description']}", $files));

                        $p->name = $plan['projectName'] ?? 'Generated Project';
                        $p->status = 'generating';
                        $p->files_planned = $files;
                        $p->appendMessage('assistant', "Planned website structure:\n{$fileList}");
                        $p->save();
                    },
                    'onFileStart' => function (string $path) use ($projectId) {
                        Project::where('id', $projectId)->update(['current_file' => $path]);
                    },
                    'onFileComplete' => function (string $path, string $code) use ($projectId) {
                        $p = Project::find($projectId);
                        if (! $p) {
                            return;
                        }
                        $files = $p->files ?? [];
                        $files[$path] = [
                            'content' => $code,
                            'hash' => DiffService::hashContent($code),
                        ];
                        $generated = $p->files_generated ?? [];
                        $generated[] = $path;

                        $p->files = $files;
                        $p->files_generated = $generated;
                        $p->current_file = null;
                        $p->appendMessage('assistant', "Created file \"{$path}\"");
                        $p->save();
                    },
                ]
            );

            $project->refresh();
            $project->status = 'completed';
            $project->version = max(1, (int) $project->version + 1);
            if (! empty($result['description'])) {
                $project->name = $result['description'];
            }
            $project->appendMessage('assistant', 'Website generation complete! You can view, edit, regenerate any section, or publish.');
            $project->save();

            return self::SUCCESS;
        } catch (\Throwable $e) {
            Log::error("[Background AI] Fatal generation error for project {$projectId}: {$e->getMessage()}");
            $p = Project::find($projectId);
            if ($p) {
                $p->status = 'failed';
                $p->error = $e->getMessage();
                $p->current_file = null;
                $p->appendMessage('assistant', "❌ Generation failed: {$e->getMessage()}");
                $p->save();
            }
            return self::FAILURE;
        }
    }
}
