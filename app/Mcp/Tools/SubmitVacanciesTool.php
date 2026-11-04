<?php

namespace App\Mcp\Tools;

use App\Http\Requests\StoreVacancyBatchRequest;
use App\Models\User;
use App\Services\VacancyBatchService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use Throwable;

/** Приём результатов поиска с теми же правилами, что и у REST API. */
class SubmitVacanciesTool extends Tool
{
    protected string $name = 'submit_vacancies';

    protected string $description = 'Save vacancies and AI assessments for the OAuth-authenticated user and queue eligible new vacancies for their subscribed Telegram chat. Repeated imports do not resend messages. delivery.status=queued confirms queueing, not completed delivery. Does not apply for jobs.';

    public function handle(Request $request, VacancyBatchService $service): Response|ResponseFactory
    {
        $user = $request->user('api');

        if (!$user instanceof User) {
            return Response::error('OAuth authentication is required.');
        }

        if ($request->get('user_id') !== null && $request->get('user_id') !== $user->id) {
            return Response::error('Cannot import vacancies for another user.');
        }

        try {
            $form = StoreVacancyBatchRequest::create('/', 'POST', [...$request->all(), 'user_id' => $user->id]);
            $validator = Validator::make($form->all(), $form->rules());

            foreach ($form->after() as $callback) {
                $validator->after($callback);
            }

            $data = $validator->validate();

            return Response::structured(['data' => $service->store($user, $data['vacancies'])]);
        } catch (ValidationException $exception) {
            return Response::error(json_encode([
                'message' => 'Invalid vacancy batch.',
                'errors' => $exception->errors(),
            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        } catch (Throwable $exception) {
            report($exception);

            return Response::error('Could not save vacancies. No successful import has been confirmed.');
        }
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'vacancies' => $schema->array()->max(100)->required()->description('Verified vacancies; use [] when none match.')
                ->items($schema->object([
                    'source' => $schema->string()->max(60)->required()->description('Stable lowercase source name, e.g. hh, linkedin, company.'),
                    'external_id' => $schema->string()->max(255)->required()->description('Stable source ID. For sites without an ID use the canonical vacancy URL.'),
                    'company' => $schema->string()->max(255)->required(),
                    'title' => $schema->string()->max(255)->required(),
                    'description' => $schema->string()->max(50000)->required(),
                    'requirements' => $schema->string()->max(20000)->nullable(),
                    'salary' => $schema->object([
                        'min' => $schema->number()->min(0)->nullable(),
                        'max' => $schema->number()->min(0)->nullable(),
                        'currency' => $schema->string()->min(3)->max(3)->required(),
                        'gross' => $schema->boolean()->nullable()->description('true=gross, false=net, null=not specified.'),
                        'period' => $schema->string()->enum(['month', 'year', 'hour']),
                    ])->withoutAdditionalProperties()->nullable(),
                    'location' => $schema->string()->max(255)->nullable(),
                    'remote_type' => $schema->string()->enum(['remote', 'hybrid', 'office', 'unknown']),
                    'english_level' => $schema->string()->max(32)->nullable(),
                    'geographic_restrictions' => $schema->string()->max(5000)->nullable(),
                    'url' => $schema->string()->max(2048)->required()->description('Canonical HTTP(S) URL of the actual vacancy.'),
                    'application_methods' => $schema->array()->max(10)->nullable()->items($schema->object([
                        'channel' => $schema->string()->enum(['email', 'linkedin', 'website'])->required(),
                        'url' => $schema->string()->max(2048)->nullable(),
                        'email' => $schema->string()->max(255)->nullable(),
                        'source_url' => $schema->string()->max(2048)->nullable()->description('Required for email: page publishing the employer address. Never guess an address.'),
                    ])->withoutAdditionalProperties()),
                    'published_at' => $schema->string()->nullable()->description('ISO 8601 publication time, or null when not known. Never substitute discovery time.'),
                    'match' => $schema->object([
                        'score' => $schema->integer()->min(0)->max(100)->required(),
                        'reason' => $schema->string()->max(5000)->required(),
                        'eligibility' => $schema->string()->enum(['eligible', 'ineligible', 'unknown'])->description('Use unknown unless candidate-country eligibility is explicitly established.'),
                        'critical_mismatches' => $schema->array()->max(30)->items($schema->string()->max(1000))->required(),
                    ])->withoutAdditionalProperties()->required(),
                ])->withoutAdditionalProperties()),
        ];
    }

    /** @return array<string, Type> */
    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'data' => $schema->object([
                'processed' => $schema->integer()->required(),
                'created' => $schema->integer()->required(),
                'existing' => $schema->integer()->required(),
                'delivery' => $schema->object([
                    'status' => $schema->string()->enum(['queued', 'skipped', 'not_configured', 'disabled'])->required(),
                    'queued' => $schema->integer()->required(),
                    'digest_id' => $schema->string()->nullable()->required(),
                    'reason' => $schema->string()->nullable()->required(),
                ])->withoutAdditionalProperties()->required(),
                'items' => $schema->array()->items($schema->object([
                    'vacancy_id' => $schema->string()->required(),
                    'match_id' => $schema->string()->required(),
                ])->withoutAdditionalProperties())->required(),
            ])->withoutAdditionalProperties()->required(),
        ];
    }

    /** Подсказки клиенту MCP не заменяют авторизацию или согласие пользователя. */
    public function annotations(): array
    {
        return [
            'readOnlyHint' => false,
            'destructiveHint' => false,
            'idempotentHint' => true,
            'openWorldHint' => true,
        ];
    }
}
