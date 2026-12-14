<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Test\Fixture;

use Crustum\Ai\Contracts\Agent;
use Crustum\Ai\Contracts\RemembersConversations;
use Crustum\Ai\Trait\PromptableTrait;

/**
 * ConversationalAgent
 *
 * Minimal conversational agent fixture with a settable conversation id.
 */
final class ConversationalAgent implements Agent, RemembersConversations
{
    use PromptableTrait;

    /**
     * @param string|null $conversationId Current conversation identifier.
     */
    public function __construct(private ?string $conversationId = null)
    {
    }

    /**
     * Describe the agent behavior.
     *
     * @return string
     */
    public function instructions(): string
    {
        return 'Answer support questions concisely.';
    }

    /**
     * @return iterable<\Crustum\Ai\Messages\Message>
     */
    public function messages(): iterable
    {
        return [];
    }

    /**
     * @param object $participant Conversation participant.
     * @return static
     */
    public function forParticipant(object $participant): static
    {
        return $this;
    }

    /**
     * @param object $user Conversation participant.
     * @return static
     */
    public function forUser(object $user): static
    {
        return $this;
    }

    /**
     * @param string $conversationId Conversation ID.
     * @param object|null $as Conversation participant.
     * @return static
     */
    public function continue(string $conversationId, ?object $as = null): static
    {
        $this->conversationId = $conversationId;

        return $this;
    }

    /**
     * @param string|null $conversationId Conversation ID.
     * @param object $as Conversation participant.
     * @return static
     */
    public function continueOrStart(?string $conversationId, object $as): static
    {
        if ($conversationId !== null) {
            $this->conversationId = $conversationId;
        }

        return $this;
    }

    /**
     * @param object $as Conversation participant.
     * @return static
     */
    public function continueLastConversation(object $as): static
    {
        return $this;
    }

    /**
     * @return bool
     */
    public function hasConversationParticipant(): bool
    {
        return true;
    }

    /**
     * @return object|null
     */
    public function conversationParticipant(): ?object
    {
        return null;
    }

    /**
     * @return string|null
     */
    public function currentConversation(): ?string
    {
        return $this->conversationId;
    }
}
