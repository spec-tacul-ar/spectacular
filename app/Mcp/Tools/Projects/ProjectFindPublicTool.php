<?php

namespace App\Mcp\Tools\Projects;

use App\Models\Project;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Name('project-find-public')]
#[Description('Find a published specification by its slug or its public URL on this installation. Returns its opaque ID and name for use with project-get. Unpublished projects cannot be found. Public visitors cannot access collaborator-only history or change feeds; fetch the full specification again to refresh it.')]
class ProjectFindPublicTool extends Tool
{
    public function handle(Request $request): Response|ResponseFactory
    {
        $validated = $request->validate([
            'reference' => ['required', 'string', 'max:2048'],
        ]);

        $reference = $validated['reference'];
        $example_url = route('specifications.show', ['project' => 'example']);
        $url_prefix = substr($example_url, 0, -strlen('example'));
        $slug = str_starts_with($reference, $url_prefix)
            ? substr($reference, strlen($url_prefix))
            : $reference;

        if (!preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug) || strlen($slug) > 100) {
            return Response::error('Published specification not found.');
        }

        $project = Project::query()->whereRelation('slug', 'name', $slug)->first();

        if (!$project || !$request->user()->can('view', $project)) {
            return Response::error('Published specification not found.');
        }

        return Response::structured([
            'id' => $project->sqid,
            'name' => $project->name,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'reference' => $schema->string()
                ->description('The published specification slug or its full public URL on this installation.')
                ->required(),
        ];
    }
}
