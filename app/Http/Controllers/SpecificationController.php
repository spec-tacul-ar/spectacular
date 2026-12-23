<?php

namespace App\Http\Controllers;

use App\Models\Project;
use Illuminate\Http\Response;

class SpecificationController extends Controller
{
    public function show(Project $project): Response
    {
        abort_unless($project->slug !== null, 404);

        $project->load(['actors', 'features.requirements.assignments.actor', 'features.requirements.criteria', 'features.requirements.unknowns']);

        return response()->view('specifications.show', compact('project'));
    }
}
