<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectAsset;
use App\Services\AI\DiffService;
use App\Services\AI\WebsiteGeneratorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProjectController extends Controller
{
    public function create(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $prompt = trim((string) $request->input('prompt', ''));
        $businessName = trim((string) $request->input('businessName', ''));
        $city = trim((string) $request->input('city', ''));
        $googleBusinessUrl = trim((string) $request->input('googleBusinessUrl', ''));
        $notes = trim((string) $request->input('notes', ''));
        $socialLinks = $request->input('socialLinks', []);

        if (is_string($socialLinks)) {
            $socialLinks = array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', $socialLinks) ?: [])));
        }

        $hasFiles = $request->hasFile('files') || $request->hasFile('photos') || $request->hasFile('priceList');

        if ($prompt === '' && $businessName === '' && $googleBusinessUrl === '' && empty($socialLinks) && ! $hasFiles) {
            return response()->json(['error' => 'prompt or business details are required'], 400);
        }

        if ($prompt === '') {
            $parts = [];
            if ($businessName !== '') {
                $parts[] = $city !== '' ? "{$businessName} in {$city}" : $businessName;
            }
            if ($notes !== '') {
                $parts[] = $notes;
            }
            $prompt = 'Build a modern, verified business website for ' . (implode('. ', $parts) ?: 'this business') . '.';
        }

        $businessInputs = array_filter([
            'businessName' => $businessName,
            'city' => $city,
            'googleBusinessUrl' => $googleBusinessUrl,
            'socialLinks' => $socialLinks,
            'notes' => $notes,
        ], fn ($v) => ! empty($v));

        $project = Project::create([
            'user_id' => $user->id,
            'name' => $businessName !== '' ? $businessName : 'Planning project...',
            'description' => $prompt,
            'files' => [],
            'messages' => [
                ['role' => 'user', 'content' => $prompt, 'timestamp' => now()->toISOString()],
                ['role' => 'assistant', 'content' => 'Planning project structure...', 'timestamp' => now()->toISOString()],
            ],
            'version' => 0,
            'published' => false,
            'status' => 'pending',
            'files_planned' => [],
            'files_generated' => [],
            'current_file' => null,
            'error' => null,
            'business_inputs' => $businessInputs,
            'business_context' => [],
        ]);

        $this->storeUploadedFiles($request, $project, 'files');
        $this->storeUploadedFiles($request, $project, 'photos', 'photo');
        $this->storeUploadedFiles($request, $project, 'priceList', 'price_list');

        $this->spawnBackgroundGeneration($project->id);

        return response()->json($project->toApiArray(true), 201);
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $projects = Project::where('user_id', $user->id)
            ->orderByDesc('updated_at')
            ->get()
            ->map(fn (Project $p) => [
                '_id' => (string) $p->id,
                'id' => $p->id,
                'name' => $p->name,
                'description' => $p->description ?? '',
                'version' => $p->version ?? 0,
                'status' => $p->status,
                'published' => (bool) $p->published,
                'createdAt' => $p->created_at?->toISOString(),
                'updatedAt' => $p->updated_at?->toISOString(),
            ]);

        return response()->json($projects);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $project = Project::where('id', $id)->where('user_id', $user->id)->first();
        if (! $project) {
            return response()->json(['error' => 'Project not found'], 404);
        }

        $data = $project->toApiArray(true);
        $data['assets'] = $project->assets()->get()->map(fn (ProjectAsset $a) => [
            'id' => $a->id,
            'name' => $a->original_name,
            'type' => $a->asset_type,
            'url' => url($a->public_url),
        ]);

        return response()->json($data);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $project = Project::where('id', $id)->where('user_id', $user->id)->first();
        if (! $project) {
            return response()->json(['error' => 'Project not found'], 404);
        }

        Storage::disk('public')->deleteDirectory("projects/{$project->id}");
        $project->delete();

        return response()->json(['success' => true]);
    }

    public function updateFiles(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $files = $request->input('files');
        if (! is_array($files)) {
            return response()->json(['error' => 'files object is required'], 400);
        }

        $project = Project::where('id', $id)->where('user_id', $user->id)->first();
        if (! $project) {
            return response()->json(['error' => 'Project not found'], 404);
        }

        $newFiles = [];
        foreach ($files as $path => $content) {
            if (is_string($content)) {
                $newFiles[$path] = [
                    'content' => $content,
                    'hash' => DiffService::hashContent($content),
                ];
            }
        }

        $project->files = $newFiles;
        $project->save();

        return response()->json($project->toApiArray(true));
    }

    public function publish(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $project = Project::where('id', $id)->where('user_id', $user->id)->first();
        if (! $project) {
            return response()->json(['error' => 'Project not found'], 404);
        }

        if (! $project->public_slug) {
            $slugBase = Str::slug($project->name ?: 'website') ?: 'website';
            $project->public_slug = $slugBase . '-' . $project->id;
        }
        $project->published = true;
        $project->save();

        return response()->json([
            'success' => true,
            'published' => true,
            'publicSlug' => $project->public_slug,
            'publicUrl' => url("/publish/{$project->id}"),
        ]);
    }

    public function publicShow(string $id): JsonResponse
    {
        $project = Project::where('id', $id)->orWhere('public_slug', $id)->first();
        if (! $project) {
            return response()->json(['error' => 'Project not found'], 404);
        }

        if (! $project->published) {
            return response()->json(['error' => 'Project is not published yet'], 403);
        }

        $filesObj = [];
        foreach (($project->files ?? []) as $path => $entry) {
            $filesObj[$path] = is_array($entry) ? ($entry['content'] ?? '') : (string) $entry;
        }

        return response()->json([
            '_id' => (string) $project->id,
            'id' => $project->id,
            'name' => $project->name,
            'description' => $project->description ?? '',
            'files' => $filesObj,
            'version' => $project->version ?? 0,
            'publicSlug' => $project->public_slug,
        ]);
    }

    public function resolve(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $project = Project::where('id', $id)->where('user_id', $user->id)->first();
        if (! $project) {
            return response()->json(['error' => 'Project not found'], 404);
        }

        $ctx = $project->business_context ?? [];
        $verified = $ctx['verifiedFacts'] ?? [];

        if ($selected = $request->input('selectedBusiness')) {
            $verified['selectedBusiness'] = $selected;
            $ctx['disambiguation'] = [];
        }

        if ($resolvedConflicts = $request->input('resolvedConflicts')) {
            if (is_array($resolvedConflicts)) {
                foreach ($resolvedConflicts as $field => $val) {
                    $verified[$field] = $val;
                }
                $ctx['conflicts'] = [];
            }
        }

        if ($manualFacts = trim((string) $request->input('manualFacts', ''))) {
            $verified['ownerConfirmedDetails'] = $manualFacts;
            $ctx['pendingQuestions'] = [];
        }

        $ctx['verifiedFacts'] = $verified;
        $ctx['needsClarification'] = false;

        $project->business_context = $ctx;
        $project->status = 'pending';
        $project->appendMessage('user', 'Confirmed business details: ' . json_encode($verified, JSON_UNESCAPED_SLASHES));
        $project->appendMessage('assistant', 'Thank you! Generating your website using only your verified details...');
        $project->save();

        $this->spawnBackgroundGeneration($project->id, skipResearch: true);

        return response()->json($project->toApiArray(true));
    }

    public function regenerateSection(Request $request, string $id, WebsiteGeneratorService $generator): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $section = trim((string) $request->input('section', ''));
        $instructions = trim((string) $request->input('instructions', ''));
        if ($section === '') {
            return response()->json(['error' => 'section is required'], 400);
        }

        $project = Project::where('id', $id)->where('user_id', $user->id)->first();
        if (! $project) {
            return response()->json(['error' => 'Project not found'], 404);
        }

        $prompt = "Regenerate ONLY the '{$section}' section of the website. Keep all other sections intact and preserve all verified business facts."
            . ($instructions !== '' ? " Specific instructions: {$instructions}" : ' Make the layout, copy, and visual hierarchy even stronger.');

        $project->status = 'revising';
        $project->appendMessage('user', "Regenerate {$section} section" . ($instructions !== '' ? ": {$instructions}" : ''));
        $project->save();

        try {
            $filesMap = $project->files ?? [];
            $manifest = [];
            $relevantFiles = [];
            foreach ($filesMap as $path => $entry) {
                $content = is_array($entry) ? ($entry['content'] ?? '') : (string) $entry;
                $hash = is_array($entry) ? ($entry['hash'] ?? DiffService::hashContent($content)) : DiffService::hashContent($content);
                $manifest[] = ['path' => $path, 'hash' => $hash, 'size' => strlen($content)];
                $relevantFiles[$path] = $content;
            }

            $result = $generator->reviseProject(
                $prompt,
                $manifest,
                $relevantFiles,
                array_slice($project->messages ?? [], -4),
                $project->business_context ?? []
            );

            $diffResult = DiffService::applyOperations($filesMap, $result['operations']);
            $project->files = $diffResult['files'];
            $project->version = (int) $project->version + 1;
            $project->status = 'completed';
            $project->appendMessage('assistant', $result['description']);
            $project->save();

            $resp = $project->toApiArray(true);
            $resp['applied'] = $diffResult['applied'];
            $resp['errors'] = $diffResult['errors'];
            $resp['aiDescription'] = $result['description'];

            return response()->json($resp);
        } catch (\Throwable $e) {
            $project->status = 'completed';
            $project->save();
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    private function storeUploadedFiles(Request $request, Project $project, string $field, ?string $forcedType = null): void
    {
        if (! $request->hasFile($field)) {
            return;
        }

        $uploaded = $request->file($field);
        $files = is_array($uploaded) ? $uploaded : [$uploaded];

        foreach ($files as $file) {
            if (! $file || ! $file->isValid()) {
                continue;
            }

            $originalName = $file->getClientOriginalName();
            $mime = $file->getMimeType() ?? '';
            $ext = strtolower($file->getClientOriginalExtension());

            $assetType = $forcedType ?? match (true) {
                $ext === 'pdf' => 'pdf',
                str_starts_with($mime, 'image/') || in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true) => 'photo',
                in_array($ext, ['csv', 'tsv', 'txt', 'json', 'xlsx'], true) => 'price_list',
                default => 'other',
            };

            $storedPath = $file->store("projects/{$project->id}/assets", 'public');
            $publicUrl = '/storage/' . ltrim($storedPath, '/');

            ProjectAsset::create([
                'project_id' => $project->id,
                'original_name' => $originalName,
                'mime_type' => $mime,
                'asset_type' => $assetType,
                'storage_path' => $storedPath,
                'public_url' => $publicUrl,
            ]);
        }
    }

    private function spawnBackgroundGeneration(int $projectId, bool $skipResearch = false): void
    {
        $phpBinary = PHP_BINARY;
        $artisan = base_path('artisan');
        $flag = $skipResearch ? ' --skip-research' : '';

        if (PHP_OS_FAMILY === 'Windows') {
            $cmd = sprintf('start /B "" "%s" "%s" project:generate %d%s > NUL 2>&1', $phpBinary, $artisan, $projectId, $flag);
            pclose(popen($cmd, 'r'));
        } else {
            $cmd = sprintf('nohup "%s" "%s" project:generate %d%s > /dev/null 2>&1 &', $phpBinary, $artisan, $projectId, $flag);
            exec($cmd);
        }
    }
}
