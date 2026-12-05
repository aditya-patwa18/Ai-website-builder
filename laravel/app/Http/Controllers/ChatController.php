<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\AI\DiffService;
use App\Services\AI\WebsiteGeneratorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ChatController extends Controller
{
    public function chat(Request $request, string $id, WebsiteGeneratorService $generator): JsonResponse
    {
        $prompt = $request->input('prompt');
        if (! is_string($prompt) || trim($prompt) === '') {
            return response()->json(['error' => 'prompt is required'], 400);
        }

        $user = $request->user();
        if (! $user) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $project = Project::where('id', $id)->where('user_id', $user->id)->first();
        if (! $project) {
            return response()->json(['error' => 'Project not found'], 404);
        }

        $project->status = 'revising';
        $project->appendMessage('user', $prompt);
        $project->save();

        try {
            $filesMap = $project->files ?? [];
            $manifest = [];
            $relevantFiles = [];

            foreach ($filesMap as $path => $entry) {
                $content = is_array($entry) ? ($entry['content'] ?? '') : (string) $entry;
                $hash = is_array($entry) ? ($entry['hash'] ?? DiffService::hashContent($content)) : DiffService::hashContent($content);
                $manifest[] = [
                    'path' => $path,
                    'hash' => $hash,
                    'size' => strlen($content),
                ];
                $relevantFiles[$path] = $content;
            }

            $recentMessages = array_map(fn ($m) => [
                'role' => $m['role'] ?? 'user',
                'content' => $m['content'] ?? '',
            ], array_slice($project->messages ?? [], -4));

            $result = $generator->reviseProject(
                $prompt,
                $manifest,
                $relevantFiles,
                $recentMessages,
                $project->business_context ?? []
            );

            $diffResult = DiffService::applyOperations($filesMap, $result['operations']);

            if (! empty($diffResult['errors'])) {
                Log::warning('[Diff] Errors applying operations', $diffResult['errors']);
            }

            $project->files = $diffResult['files'];
            $project->version = (int) $project->version + 1;
            $project->status = 'completed';

            $assistantMsg = $result['description'];
            if (! empty($diffResult['errors'])) {
                $assistantMsg .= "\n\nSome operations failed: " . implode(', ', $diffResult['errors']);
            }
            $project->appendMessage('assistant', $assistantMsg);
            $project->save();

            $response = $project->toApiArray(true);
            $response['applied'] = $diffResult['applied'];
            $response['errors'] = $diffResult['errors'];
            $response['aiDescription'] = $result['description'];

            return response()->json($response);
        } catch (\Throwable $e) {
            Log::error("[AI Revision Error] {$e->getMessage()}");
            $project->status = 'completed';
            $project->save();

            return response()->json([
                'error' => $e->getMessage() ?: 'Failed to process revision request',
            ], 500);
        }
    }
}
