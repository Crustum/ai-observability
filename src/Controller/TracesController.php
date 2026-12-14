<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Controller;

use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\Validation\Validator;

/**
 * Trace inspection: filtered list and single-trace detail.
 */
class TracesController extends AiObservabilityController
{
    /**
     * List trace summaries with pagination metadata.
     *
     * @return \Cake\Http\Response
     */
    public function index(): Response
    {
        $filters = [];

        foreach ($this->request->getQueryParams() as $key => $value) {
            if ($value !== '' && $value !== null) {
                $filters[$key] = $value;
            }
        }

        $errors = [];

        foreach (['has_error', 'has_tool_calls', 'include_filter_options'] as $boolean) {
            if (! array_key_exists($boolean, $filters)) {
                continue;
            }

            $coerced = $this->toBool($filters[$boolean]);

            if ($coerced === null) {
                $errors[$boolean] = ['boolean' => 'Must be a boolean.'];

                continue;
            }

            $filters[$boolean] = $coerced;
        }

        $errors += $this->indexValidator()->validate($filters);

        if ($errors !== []) {
            return $this->invalid($errors);
        }

        if (
            isset($filters['started_after'], $filters['started_before'])
            && $filters['started_after'] > $filters['started_before']
        ) {
            return $this->invalid(['started_before' => ['before' => 'Must be on or after the start date.']]);
        }

        return $this->json($this->queryRepository()->paginate($filters));
    }

    /**
     * Show one trace with its spans and events.
     *
     * @param string $traceId Trace identifier.
     * @return \Cake\Http\Response
     */
    public function show(string $traceId): Response
    {
        $trace = $this->queryRepository()->find($traceId);

        if ($trace === null) {
            throw new NotFoundException('Trace not found.');
        }

        return $this->json($trace);
    }

    /**
     * Trace list filter rules.
     *
     * @return \Cake\Validation\Validator
     */
    protected function indexValidator(): Validator
    {
        $validator = new Validator();
        $validator
            ->allowEmptyString('search')
            ->maxLength('search', 500)
            ->allowEmptyString('status')
            ->inList('status', ['running', 'successful', 'failed', 'cancelled'])
            ->allowEmptyString('provider')
            ->maxLength('provider', 255)
            ->allowEmptyString('model')
            ->maxLength('model', 255)
            ->allowEmptyString('agent_class')
            ->maxLength('agent_class', 255)
            ->allowEmptyString('span_type')
            ->inList('span_type', [
                'agent',
                'model',
                'tool',
                'mcp',
                'embedding',
                'rerank',
                'vector_store',
                'image',
                'audio',
                'transcription',
                'internal',
            ])
            ->allowEmptyString('feature')
            ->maxLength('feature', 255)
            ->allowEmptyString('user')
            ->maxLength('user', 255)
            ->allowEmptyString('conversation_id')
            ->maxLength('conversation_id', 36)
            ->add('has_error', 'boolean', ['rule' => 'boolean'])
            ->add('has_tool_calls', 'boolean', ['rule' => 'boolean'])
            ->allowEmptyString('min_duration')
            ->integer('min_duration')
            ->greaterThanOrEqual('min_duration', 0)
            ->allowEmptyString('started_after')
            ->date('started_after', ['ymd'])
            ->allowEmptyString('started_before')
            ->date('started_before', ['ymd'])
            ->allowEmptyString('page')
            ->integer('page')
            ->greaterThanOrEqual('page', 1)
            ->allowEmptyString('per_page')
            ->integer('per_page')
            ->greaterThanOrEqual('per_page', 1)
            ->lessThanOrEqual('per_page', 100)
            ->add('include_filter_options', 'boolean', ['rule' => 'boolean']);

        return $validator;
    }

    /**
     * Coerce a query value to boolean, or null when unrecognized.
     *
     * @param mixed $value Query value.
     * @return bool|null Coerced value.
     */
    protected function toBool(mixed $value): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value)) {
            return $value === 1 ? true : ($value === 0 ? false : null);
        }

        if (! is_string($value)) {
            return null;
        }

        return match (strtolower($value)) {
            '1', 'true', 'on', 'yes' => true,
            '0', 'false', 'off', 'no', '' => false,
            default => null,
        };
    }
}
