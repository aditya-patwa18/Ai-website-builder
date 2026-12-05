<?php

namespace Tests\Feature;

use App\Http\Middleware\JwtAuthMiddleware;
use App\Models\Project;
use App\Models\ProjectAsset;
use App\Models\User;
use App\Services\AI\CodeValidator;
use App\Services\AI\ContentNormalizer;
use App\Services\AI\DiffService;
use App\Services\Business\BusinessResearchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ApiFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_auth_register_login_me_and_logout_flow(): void
    {
        $reg = $this->postJson('/api/auth/register', [
            'name' => 'Alice Owner',
            'email' => 'alice@example.com',
            'password' => 'secret123',
        ]);
        $reg->assertStatus(201)->assertJsonPath('user.email', 'alice@example.com');
        $token = $reg->getCookie('token', false)->getValue();
        $this->assertNotEmpty($token);

        $me = $this->withCredentials()->withUnencryptedCookie('token', $token)->getJson('/api/auth/me');
        $me->assertStatus(200)->assertJsonPath('user.name', 'Alice Owner');

        $login = $this->postJson('/api/auth/login', [
            'email' => 'alice@example.com',
            'password' => 'secret123',
        ]);
        $login->assertStatus(201)->assertJsonPath('user.email', 'alice@example.com');

        $logout = $this->postJson('/api/auth/logout');
        $logout->assertStatus(200)->assertJson(['success' => true]);
    }

    public function test_project_crud_files_update_and_publish_flow(): void
    {
        $user = User::create([
            'name' => 'Bob',
            'email' => 'bob@example.com',
            'password' => 'password123',
        ]);
        $token = JwtAuthMiddleware::createToken(['userId' => (string) $user->id, 'email' => $user->email]);

        $project = Project::create([
            'user_id' => $user->id,
            'name' => 'Bob Bakery',
            'description' => 'Bakery website',
            'files' => [
                '/App.js' => ['content' => "import React from 'react';\nexport default function App(){ return <h1>Bob Bakery</h1>; }\n", 'hash' => 'abc123'],
            ],
            'messages' => [],
            'version' => 1,
            'status' => 'completed',
        ]);

        $this->withCredentials()->withUnencryptedCookie('token', $token)
            ->getJson('/api/projects')
            ->assertStatus(200)
            ->assertJsonCount(1)
            ->assertJsonPath('0.name', 'Bob Bakery');

        $this->getJson("/api/projects/public/{$project->id}")->assertStatus(403);

        $updateResp = $this->withCredentials()->withUnencryptedCookie('token', $token)
            ->putJson("/api/projects/{$project->id}/files", [
                'files' => [
                    '/App.js' => "import React from 'react';\nexport default function App(){ return <h1>Updated Bakery</h1>; }\n",
                ],
            ])
            ->assertStatus(200);
        $this->assertSame(
            "import React from 'react';\nexport default function App(){ return <h1>Updated Bakery</h1>; }",
            $updateResp->json('files')['/App.js'] ?? null
        );

        $this->withCredentials()->withUnencryptedCookie('token', $token)
            ->postJson("/api/projects/{$project->id}/publish")
            ->assertStatus(200)
            ->assertJson(['success' => true, 'published' => true]);

        $this->getJson("/api/projects/public/{$project->id}")
            ->assertStatus(200)
            ->assertJsonPath('name', 'Bob Bakery');
    }

    public function test_business_research_detects_conflicts_blocked_social_and_disambiguation(): void
    {
        Storage::fake('public');

        Http::fake([
            'https://www.instagram.com/*' => Http::response('Login required', 403),
            'https://html.duckduckgo.com/*' => Http::response(
                '<a class="result__a" href="https://aroma-one.com">Aroma Coffee Roasters</a>'
                . '<a class="result__snippet">Specialty coffee in Austin. Call 512-555-0101.</a>'
                . '<a class="result__a" href="https://aroma-two.com">Aroma Coffee Shop</a>'
                . '<a class="result__snippet">Artisan cafe in Austin.</a>',
                200
            ),
        ]);

        $user = User::create([
            'name' => 'Owner',
            'email' => 'owner@example.com',
            'password' => 'password123',
        ]);

        $project = Project::create([
            'user_id' => $user->id,
            'name' => 'Aroma Coffee',
            'description' => 'Coffee shop website',
            'business_inputs' => [
                'businessName' => 'Aroma Coffee',
                'city' => 'Austin',
                'socialLinks' => ['https://www.instagram.com/aromacoffee/'],
            ],
        ]);

        $csvPath = "projects/{$project->id}/assets/menu.csv";
        Storage::disk('public')->put($csvPath, "Item,Price\nEspresso,$4.00\nCall us: 512-555-0202");
        ProjectAsset::create([
            'project_id' => $project->id,
            'original_name' => 'menu.csv',
            'mime_type' => 'text/csv',
            'asset_type' => 'price_list',
            'storage_path' => $csvPath,
            'public_url' => '/storage/' . $csvPath,
        ]);

        $service = app(BusinessResearchService::class);
        $ctx = $service->research($project);

        $this->assertNotEmpty($ctx['blockedSources']);
        $this->assertSame('instagram.com', $ctx['blockedSources'][0]['label']);

        $this->assertNotEmpty($ctx['conflicts']);
        $this->assertSame('phone', $ctx['conflicts'][0]['field']);

        $this->assertCount(2, $ctx['disambiguation']);
        $this->assertTrue($ctx['needsClarification']);
    }

    public function test_code_validator_normalizer_and_diff_service(): void
    {
        $raw = "```jsx\nfunction Hero() {\n  return <div class='p-4'><img src='/a.png'></div>;\n}\n```";
        $normalized = ContentNormalizer::normalize($raw);
        $res = CodeValidator::validateAndFixCode($normalized, '/components/Hero.js');

        $this->assertStringContainsString("import React from 'react';", $res['code']);
        $this->assertStringContainsString('className=', $res['code']);
        $this->assertStringContainsString('<img src=\'/a.png\' />', $res['code']);
        $this->assertStringContainsString('export default Hero;', $res['code']);

        $files = [
            '/App.js' => ['content' => "<h1>Old Title</h1>", 'hash' => '111'],
        ];
        $diff = DiffService::applyOperations($files, [
            ['op' => 'update', 'path' => '/App.js', 'search' => '<h1>Old Title</h1>', 'replace' => '<h1>New Title</h1>'],
        ]);
        $this->assertEmpty($diff['errors']);
        $this->assertSame('<h1>New Title</h1>', $diff['files']['/App.js']['content']);
    }
}
