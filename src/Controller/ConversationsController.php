<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Controller;

use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\Validation\Validator;

/**
 * Conversation inspection: paginated user chats and single-chat turns.
 */
class ConversationsController extends AiObservabilityController
{
    /**
     * List conversation summaries with pagination metadata.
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

        if (array_key_exists('include_filter_options', $filters)) {
            $coerced = $this->toBool($filters['include_filter_options']);

            if ($coerced === null) {
                return $this->invalid(['include_filter_options' => ['boolean' => 'Must be a boolean.']]);
            }

            $filters['include_filter_options'] = $coerced;
        }

        $errors = $this->indexValidator()->validate($filters);

        if ($errors !== []) {
            return $this->invalid($errors);
        }

        if (
            isset($filters['started_after'], $filters['started_before'])
            && $filters['started_after'] > $filters['started_before']
        ) {
            return $this->invalid(['started_before' => ['before' => 'Must be on or after the start date.']]);
        }

        return $this->json($this->queryRepository()->paginateConversations($filters));
    }

    /**
     * Show one conversation with its turns in chronological order.
     *
     * @param string $conversationId Conversation identifier.
     * @return \Cake\Http\Response
     */
    public function show(string $conversationId): Response
    {
        $filters = [];

        foreach ($this->request->getQueryParams() as $key => $value) {
            if ($value !== '' && $value !== null) {
                $filters[$key] = $value;
            }
        }

        $errors = $this->showValidator()->validate($filters);

        if ($errors !== []) {
            return $this->invalid($errors);
        }

        $conversation = $this->queryRepository()->findConversation($conversationId, $filters);

        if ($conversation === null) {
            throw new NotFoundException('Conversation not found.');
        }

        return $this->json($conversation);
    }

    /**
     * Conversation list filter rules.
     *
     * @return \Cake\Validation\Validator
     */
    protected function indexValidator(): Validator
    {
        $validator = new Validator();
        $validator
            ->allowEmptyString('search')
            ->maxLength('search', 500)
            ->allowEmptyString('provider')
            ->maxLength('provider', 255)
            ->allowEmptyString('model')
            ->maxLength('model', 255)
            ->allowEmptyString('agent_class')
            ->maxLength('agent_class', 255)
            ->allowEmptyString('feature')
            ->maxLength('feature', 255)
            ->allowEmptyString('user')
            ->maxLength('user', 255)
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

    /**
     * Conversation detail filter rules.
     *
     * @return \Cake\Validation\Validator
     */
    protected function showValidator(): Validator
    {
        $validator = new Validator();
        $validator
            ->allowEmptyString('search')
            ->maxLength('search', 500);

        return $validator;
    }
}
