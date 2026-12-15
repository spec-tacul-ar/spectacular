<?php

namespace App\Mcp\Tools\Requirements;

use App\Actions\Requirements\MarkRequirementUnverified;
use App\Actions\Requirements\MarkRequirementVerified;
use App\Models\Requirement;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
#[Name('requirement-set-verification')]
#[Description(
    'Marks a requirement verified or unverified. Verified means a human has checked the work and believes it is ready. Record that decision only when explicitly asked, the requirement is unblocked and all existing criteria are met. '
    . 'Do not use it to advance a draft requirement. Verification clears its draft status. Criterion readiness alone does not establish requirement verification.',
)]
class RequirementSetVerificationTool extends Tool
{
    public function handle(Request $request): Response|ResponseFactory
    {
        $validated = $request->validate([
            'id' => ['required', 'string'],
            'is_verified' => ['required', 'boolean'],
        ]);

        try {
            $requirement = (new Requirement())->resolveRouteBinding($validated['id']);
        } catch (ModelNotFoundException) {
            return Response::error('Requirement not found or cannot be edited.');
        }

        if (!$request->user()->can('update', $requirement)) {
            return Response::error('Requirement not found or cannot be edited.');
        }

        DB::transaction(fn() => $validated['is_verified']
            ? (new MarkRequirementVerified())->handle($requirement)
            : (new MarkRequirementUnverified())->handle($requirement));

        return Response::structured(['success' => true]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()
                ->description('The requirement ID returned by project-get, requirement-get, or project-get-changes.')
                ->required(),
            'is_verified' => $schema->boolean()
                ->description('True to mark a non-draft requirement verified only when explicitly instructed by the user. False to mark it unverified.')
                ->required(),
        ];
    }
}
