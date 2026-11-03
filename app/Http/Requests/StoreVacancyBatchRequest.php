<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** Проверить контракт JSON, присланного поисковым агентом. */
class StoreVacancyBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'uuid', 'exists:users,id'],
            'vacancies' => ['present', 'array', 'list', 'max:100'],
            'vacancies.*' => ['required', 'array:source,external_id,company,title,description,requirements,salary,location,remote_type,english_level,geographic_restrictions,url,application_methods,published_at,match'],
            'vacancies.*.source' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9_-]+$/'],
            'vacancies.*.external_id' => ['required', 'string', 'max:255'],
            'vacancies.*.company' => ['required', 'string', 'max:255'],
            'vacancies.*.title' => ['required', 'string', 'max:255'],
            'vacancies.*.description' => ['required', 'string', 'max:50000'],
            'vacancies.*.requirements' => ['nullable', 'string', 'max:20000'],
            'vacancies.*.salary' => ['nullable', 'array:min,max,currency,gross,period'],
            'vacancies.*.salary.min' => ['nullable', 'numeric', 'min:0'],
            'vacancies.*.salary.max' => ['nullable', 'numeric', 'min:0'],
            'vacancies.*.salary.currency' => ['required_with:vacancies.*.salary', 'string', 'regex:/^[A-Z]{3}$/'],
            'vacancies.*.salary.gross' => ['nullable', 'boolean'],
            'vacancies.*.salary.period' => ['sometimes', 'in:month,year,hour'],
            'vacancies.*.location' => ['nullable', 'string', 'max:255'],
            'vacancies.*.remote_type' => ['sometimes', 'in:remote,hybrid,office,unknown'],
            'vacancies.*.english_level' => ['nullable', 'string', 'max:32'],
            'vacancies.*.geographic_restrictions' => ['nullable', 'string', 'max:5000'],
            'vacancies.*.url' => ['required', 'url:http,https', 'max:2048', 'distinct'],
            'vacancies.*.application_methods' => ['nullable', 'array', 'list', 'max:10'],
            'vacancies.*.application_methods.*' => ['array:channel,url,email,source_url'],
            'vacancies.*.application_methods.*.channel' => ['required', 'in:email,linkedin,website'],
            'vacancies.*.application_methods.*.url' => ['nullable', 'url:http,https', 'max:2048'],
            'vacancies.*.application_methods.*.email' => ['nullable', 'email:rfc', 'max:255'],
            'vacancies.*.application_methods.*.source_url' => ['nullable', 'url:http,https', 'max:2048'],
            'vacancies.*.published_at' => ['nullable', 'date', 'before_or_equal:now'],
            'vacancies.*.match' => ['required', 'array:score,reason,eligibility,critical_mismatches'],
            'vacancies.*.match.score' => ['required', 'integer', 'between:0,100'],
            'vacancies.*.match.reason' => ['required', 'string', 'max:5000'],
            'vacancies.*.match.eligibility' => ['sometimes', 'in:eligible,ineligible,unknown'],
            'vacancies.*.match.critical_mismatches' => ['present', 'array', 'list', 'max:30'],
            'vacancies.*.match.critical_mismatches.*' => ['string', 'max:1000'],
        ];
    }

    /** Проверить связанные поля, которые нельзя надёжно проверить по отдельности. */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $identities = [];

            foreach ((array) $this->input('vacancies', []) as $index => $vacancy) {
                if (!is_array($vacancy)) {
                    continue;
                }

                if (is_string($vacancy['source'] ?? null) && is_string($vacancy['external_id'] ?? null)) {
                    $identity = json_encode([$vacancy['source'], $vacancy['external_id']]);
                    if (isset($identities[$identity])) {
                        $validator->errors()->add('vacancies.'.$index.'.external_id', 'Duplicate source and external_id within the batch.');
                    }
                    $identities[$identity] = true;
                }

                $salary = $vacancy['salary'] ?? null;
                if (is_array($salary) && isset($salary['min'], $salary['max']) && is_numeric($salary['min']) && is_numeric($salary['max']) && $salary['max'] < $salary['min']) {
                    $validator->errors()->add('vacancies.'.$index.'.salary.max', 'Maximum salary must not be less than minimum salary.');
                }

                foreach ((array) ($vacancy['application_methods'] ?? []) as $methodIndex => $method) {
                    if (is_array($method) && ($method['channel'] ?? null) === 'email' && (empty($method['email']) || empty($method['source_url']))) {
                        $validator->errors()->add('vacancies.'.$index.'.application_methods.'.$methodIndex, 'An email application requires a published email and its source URL.');
                    }
                }
            }
        }];
    }
}
