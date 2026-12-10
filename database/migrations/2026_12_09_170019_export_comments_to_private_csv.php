<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

return new class extends Migration {
    public function up(): void
    {
        $filename = 'comments-export.csv';

        if (Storage::disk('local')->exists($filename)) {
            throw new RuntimeException('The comments export already exists: ' . $filename);
        }

        if (!DB::table('comments')->exists()) {
            return;
        }

        $stream = tmpfile();

        if ($stream === false) {
            throw new RuntimeException('Unable to create a temporary comments export.');
        }

        try {
            $columns = ['id', 'account_id', 'project_id', 'message', 'commentable_type', 'commentable_id', 'created_at', 'updated_at'];

            if (fputcsv($stream, $columns, escape: '') === false) {
                throw new RuntimeException('Unable to write the comments export.');
            }

            foreach (DB::table('comments')->select($columns)->orderBy('id')->lazy() as $comment) {
                if (fputcsv($stream, (array) $comment, escape: '') === false) {
                    throw new RuntimeException('Unable to write the comments export.');
                }
            }

            if (!rewind($stream) || !Storage::disk('local')->put($filename, $stream, 'private')) {
                throw new RuntimeException('Unable to save the comments export to private storage.');
            }
        } finally {
            fclose($stream);
        }

        echo 'Comments exported to ' . Storage::disk('local')->path($filename) . PHP_EOL;
    }

    public function down(): void
    {
        $filename = 'comments-export.csv';

        if (!Storage::disk('local')->exists($filename)) {
            return;
        }

        $stream = Storage::disk('local')->readStream($filename);

        if ($stream === false) {
            throw new RuntimeException('Unable to read the comments export.');
        }

        try {
            $columns = ['id', 'account_id', 'project_id', 'message', 'commentable_type', 'commentable_id', 'created_at', 'updated_at'];

            if (fgetcsv($stream, escape: '') !== $columns) {
                throw new RuntimeException('Invalid comments export header.');
            }

            DB::transaction(function () use ($stream, $columns) {
                while (($row = fgetcsv($stream, escape: '')) !== false) {
                    if (count($row) !== count($columns)) {
                        throw new RuntimeException('Invalid comments export row.');
                    }

                    $comment = array_combine($columns, $row);

                    foreach (['commentable_type', 'commentable_id', 'created_at', 'updated_at'] as $column) {
                        if ($comment[$column] === '') {
                            $comment[$column] = null;
                        }
                    }

                    DB::table('comments')->insert($comment);
                }

                if (!feof($stream)) {
                    throw new RuntimeException('Unable to read the comments export.');
                }
            });
        } finally {
            fclose($stream);
        }

        if (!Storage::disk('local')->delete($filename)) {
            throw new RuntimeException('Comments were restored, but the comments export could not be deleted: ' . $filename);
        }
    }
};
