<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        DB::transaction(function () {
            DB::table('requirements')
                ->select('requirements.id', 'requirements.description', 'projects.locale')
                ->join('features', 'requirements.feature_id', '=', 'features.id')
                ->join('projects', 'features.project_id', '=', 'projects.id')
                ->orderBy('requirements.id')
                ->chunkById(100, function ($requirements) {
                    foreach ($requirements as $requirement) {
                        $tasks = DB::table('tasks')
                            ->where('requirement_id', $requirement->id)
                            ->whereNull('deleted_at')
                            ->orderBy('weight')
                            ->orderBy('id')
                            ->get(['name', 'is_complete']);

                        if ($tasks->isEmpty()) {
                            continue;
                        }

                        $heading = e(__('Tasks', locale: $requirement->locale));
                        $complete = e(__('Complete', locale: $requirement->locale));

                        $description = $requirement->description ?? '';
                        $description .= '<h5>' . $heading . '</h5><ul>';

                        foreach ($tasks as $task) {
                            $description .= '<li>' . e($task->name) . ($task->is_complete ? ' [' . $complete . ']' : '') . '</li>';
                        }

                        $description .= '</ul>';

                        DB::table('requirements')->where('id', $requirement->id)->update([
                            'description' => $description,
                        ]);
                    }
                }, 'requirements.id', 'id');
        });

        Schema::drop('tasks');

        Schema::create('criteria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requirement_id')->constrained();
            $table->string('name');
            $table->boolean('is_complete')->default(false);
            $table->tinyInteger('weight')->unsigned()->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->uuid('uuid')->unique();
            $table->binary('history')->nullable();
        });

    }

    public function down(): void
    {
        throw new RuntimeException('This migration cannot be reversed. Restore a pre-migration backup to recover tasks.');
    }
};
