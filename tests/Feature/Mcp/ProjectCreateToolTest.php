<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Tools\Projects\ProjectCreateTool;
use App\Models\Account;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsApiFixtures;
use Tests\Support\DirectSpecificationsServer;
use Tests\TestCase;

class ProjectCreateToolTest extends TestCase
{
    use BuildsApiFixtures;
    use RefreshDatabase;

    public function test_project_creation_can_be_discovered_and_executed_through_the_mcp_endpoint(): void
    {
        $account = $this->actingAsAccount(scopes: ['mcp:use']);

        $search = $this->postJson('/mcp/specifications', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => 'search_tools', 'arguments' => ['query' => 'project-create']],
        ])->assertOk();
        $catalog = json_decode($search->json('result.content.0.text'), true, flags: JSON_THROW_ON_ERROR);
        $tool_name = $catalog['tools'][0]['name'];
        $this->assertSame('project-create', $tool_name);

        $response = $this->postJson('/mcp/specifications', [
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => 'tools/call',
            'params' => [
                'name' => 'execute_tools',
                'arguments' => ['calls' => [[
                    'name' => $tool_name,
                    'arguments' => [
                        'name' => 'Order tracking',
                        'description' => '<p>Track orders from checkout to delivery.</p>',
                        'locale' => 'fr',
                    ],
                ]]],
            ],
        ])->assertOk();

        $message = json_decode(Str::after($response->streamedContent(), 'data: '), true, flags: JSON_THROW_ON_ERROR);
        $execution = json_decode($message['result']['content'][0]['text'], true, flags: JSON_THROW_ON_ERROR);
        $project = Project::sole();

        $this->assertTrue($execution['ok']);
        $this->assertSame(['success' => true, 'id' => $project->sqid], $execution['results'][0]['structuredContent']);
        $this->assertSame('Order tracking', $project->name);
        $this->assertSame('<p>Track orders from checkout to delivery.</p>', $project->description);
        $this->assertSame('fr', $project->locale);
        $this->assertTrue($account->owns($project));
    }

    public function test_project_creation_honours_a_denial_from_the_gate(): void
    {
        $account = Account::factory()->create();
        Gate::before(fn(Account $account, string $ability, array $arguments): ?bool
            => $ability === 'create' && $arguments === [Project::class] ? false : null);

        DirectSpecificationsServer::actingAs($account)
            ->tool(ProjectCreateTool::class, ['name' => 'Order tracking'])
            ->assertHasErrors(['This action is unauthorized.']);

        $this->assertDatabaseEmpty('projects');
    }
}
