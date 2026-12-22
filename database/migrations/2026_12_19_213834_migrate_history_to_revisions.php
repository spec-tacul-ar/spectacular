<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Sqids\SqidsInterface;

return new class extends Migration {
    protected SqidsInterface $sqids;

    public function __construct()
    {
        $this->sqids = app(SqidsInterface::class);
    }

    public function up(): void
    {
        DB::table('revisions')->truncate();

        $models = [
            [
                'table' => 'actors',
                'morph' => 'actor',
                'query' => fn($query) => $query->addSelect('actors.project_id'),
            ], [
                'table' => 'assignments',
                'morph' => 'assignment',
                'query' => fn($query) => $query
                    ->join('requirements', 'requirements.id', '=', 'assignments.requirement_id')
                    ->join('features', 'features.id', '=', 'requirements.feature_id')
                    ->addSelect('features.project_id'),
            ], [
                'table' => 'criteria',
                'morph' => 'criterion',
                'query' => fn($query) => $query
                    ->join('requirements', 'requirements.id', '=', 'criteria.requirement_id')
                    ->join('features', 'features.id', '=', 'requirements.feature_id')
                    ->addSelect('features.project_id'),
            ], [
                'table' => 'features',
                'morph' => 'feature',
                'query' => fn($query) => $query->addSelect('features.project_id'),
            ], [
                'table' => 'projects',
                'morph' => 'project',
                'query' => fn($query) => $query->addSelect('projects.id as project_id'),
            ], [
                'table' => 'requirements',
                'morph' => 'requirement',
                'query' => fn($query) => $query
                    ->join('features', 'features.id', '=', 'requirements.feature_id')
                    ->addSelect('features.project_id'),
            ], [
                'table' => 'unknowns',
                'morph' => 'unknown',
                'query' => fn($query) => $query
                    ->join('requirements', 'requirements.id', '=', 'unknowns.requirement_id')
                    ->join('features', 'features.id', '=', 'requirements.feature_id')
                    ->addSelect('features.project_id'),
            ],
        ];

        foreach ($models as $model) {
            DB::table($model['table'])
                ->select([
                    $model['table'] . '.id',
                    $model['table'] . '.created_at',
                    $model['table'] . '.history',
                ])
                ->orderBy($model['table'] . '.id')
                ->tap($model['query'])
                ->lazy()->each(function ($record) use ($model) {
                    DB::table('revisions')->insert([
                        'project_id' => $record->project_id,
                        'revisionable_type' => $model['morph'],
                        'revisionable_id' => $record->id,
                        'account_id' => null,
                        'is_ai' => false,
                        'data' => null,
                        'timestamp' => CarbonImmutable::parse($record->created_at)->utc()->format('Y-m-d H:i:s.u'),
                    ]);

                    if ($record->history === null) {
                        return;
                    }

                    $history = json_decode(gzdecode($record->history), true, flags: JSON_THROW_ON_ERROR);

                    foreach ($history as $item) {
                        if (empty($item['timestamp']) || !is_array($item['data'] ?? null)) {
                            throw new RuntimeException("Invalid revision for {$model['morph']} {$record->id}.");
                        }

                        // Some legacy entries only changed fields we no longer version.
                        $data = $item['data'];
                        unset($data['archived_at'], $data['updated_at']);

                        if (!$data) {
                            continue;
                        }

                        DB::table('revisions')->insert([
                            'project_id' => $record->project_id,
                            'revisionable_type' => $model['morph'],
                            'revisionable_id' => $record->id,
                            'account_id' => $this->findUserId($item['account_id'] ?? null),
                            'is_ai' => $item['is_ai'] ?? false,
                            'data' => json_encode($data, JSON_THROW_ON_ERROR),
                            'timestamp' => CarbonImmutable::parse($item['timestamp'])->utc()->format('Y-m-d H:i:s.u'),
                        ]);
                    }
                });
        }
    }

    public function down(): void
    {
        DB::table('revisions')->truncate();
    }

    protected function findUserId(?string $sqid): ?int
    {
        if ($sqid === null) {
            return null;
        }

        $ids = $this->sqids->decode($sqid);

        if (count($ids) !== 1 || $this->sqids->encode($ids) !== $sqid) {
            return null;
        }

        return DB::table('accounts')->where('id', $ids[0])->value('id');
    }
};
