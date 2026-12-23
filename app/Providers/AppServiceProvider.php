<?php

namespace App\Providers;

use App\Models\Account;
use App\Models\Actor;
use App\Models\Assignment;
use App\Models\Criterion;
use App\Models\Feature;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\Unknown;
use App\Policies\TokenPolicy;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Laravel\Mcp\Request as McpRequest;
use Laravel\Passport\Passport;
use Laravel\Passport\Token;
use Sqids\SqidsInterface;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Auth::provider('eloquent', function ($app, array $config) {
            return new class ($app['hash'], $config['model']) extends EloquentUserProvider {
                public function retrieveById($identifier)
                {
                    try {
                        return $this->createModel()->resolveRouteBinding($identifier);
                    } catch (ModelNotFoundException $exception) {
                        return null;
                    }
                }

                public function retrieveByToken($identifier, #[\SensitiveParameter] $token)
                {
                    $account = $this->retrieveById($identifier);

                    if (! $account) {
                        return null;
                    }

                    $rememberToken = $account->getRememberToken();

                    return $rememberToken && hash_equals($rememberToken, $token) ? $account : null;
                }
            };
        });

        Blueprint::macro('revisionable', function (): void {
            $this->softDeletes();
            $this->uuid('uuid')->unique();
        });

        Builder::macro('createOrFail', function (array $attributes = []): Model {
            $model = $this->make($attributes);
            $model->saveOrFail();

            return $model;
        });

        Gate::policy(Token::class, TokenPolicy::class);

        Lang::addJsonPath(lang_path('spectacular'));

        Passport::authorizationView(function ($parameters) {
            return view('mcp.authorize', $parameters);
        });

        Passport::cookie('spectacular_token');

        Relation::enforceMorphMap([
            'account' => Account::class,
            'actor' => Actor::class,
            'assignment' => Assignment::class,
            'criterion' => Criterion::class,
            'feature' => Feature::class,
            'project' => Project::class,
            'requirement' => Requirement::class,
            'unknown' => Unknown::class,
        ]);

        HttpRequest::macro('isMcp', fn() => app()->bound('mcp.request'));

        McpRequest::macro('decodeSqid', function (string $field): ?int {
            $sqid = $this->get($field);

            if (!is_string($sqid)) {
                return null;
            }

            $sqids = app(SqidsInterface::class);
            $ids = $sqids->decode($sqid);

            return count($ids) === 1 && $sqids->encode($ids) === $sqid ? $ids[0] : null;
        });

        // Don't let the HTTP Host header dictate URLs.
        URL::useOrigin(config('app.url'));
    }
}
