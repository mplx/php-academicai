<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

namespace Mplx\Academicai;

use Mplx\Academicai\Exception\AcademicaiException;
use Mplx\Academicai\Internal\Text;

/**
 * A chat request for a model. Every method returns a changed copy.
 *
 * Fields without a method of their own are set with `withField`, in the API's camelCase:
 * `temperature`, `maxTokens`, `maxCompletionTokens`, `verbosity`, `seed`, `stop`,
 * `frequencyPenalty`, `presencePenalty`. Which model takes which is the service's to decide.
 *
 *     $request = new ChatRequest('gpt-4o')->withField('maxTokens', 1000);
 */
final readonly class ChatRequest implements \JsonSerializable
{
    /** @var array<array-key, mixed> */
    private array $fields;

    /**
     * @param string $model the model, such as `gpt-4o`; `Client::models` lists them
     *
     * @throws AcademicaiException when the model is blank
     */
    public function __construct(string $model)
    {
        if (Text::isBlank($model)) {
            throw Text::refusal('ChatRequest: the model is blank');
        }
        $this->setFields(['model' => $model, 'messages' => []]);
    }

    /**
     * A request from an array in the API's fields, such as a stored `toArray`. `Client::chat`
     * checks it before sending.
     *
     * @param array<array-key, mixed> $fields
     */
    public static function fromArray(array $fields): self
    {
        $messages = $fields['messages'] ?? null;
        if (!\is_array($messages) || !array_is_list($messages)) {
            throw Text::refusal('fromArray: a request is an array with a messages list');
        }
        return self::of($fields);
    }

    /**
     * The request in the API's fields, the `withSystem` text as `system`.
     *
     * @return array<array-key, mixed>
     */
    public function toArray(): array
    {
        return $this->fields;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->fields;
    }

    /** The request with a field of the API set, `messages` excepted. */
    public function withField(string $name, mixed $value): self
    {
        if ($name === '' || $name === 'messages') {
            throw Text::refusal(
                'withField: a field name, not messages (use addMessage), got ' . Text::shown($name),
            );
        }
        $fields = $this->fields;
        $fields[$name] = $value;
        return self::of($fields);
    }

    /**
     * The request with one more message.
     *
     * @param string $role `user` or `assistant`
     */
    public function addMessage(string $role, string $content): self
    {
        if (!\in_array($role, Client::ROLES, true)) {
            throw Text::refusal(
                'addMessage: the role is user or assistant '
                . '(the service has no system role: use withSystem), got ' . Text::shown($role),
            );
        }
        $fields = $this->fields;
        $fields['messages'] = [...$this->messages(), ['role' => $role, 'content' => $content]];
        return self::of($fields);
    }

    /** The request with one more user message. */
    public function addUserText(string $text): self
    {
        return $this->addMessage('user', $text);
    }

    /**
     * The request with the reply's answer as the assistant's turn. The service keeps no history:
     * every request carries all of it.
     */
    public function addReply(Reply $reply): self
    {
        return $this->addMessage('assistant', $reply->text());
    }

    /**
     * The request with instructions for the model.
     *
     * The service refuses a `system` message, so the text is kept apart and sent before the first
     * user message's text, or as a user message of its own when the conversation starts otherwise.
     * Called again, it replaces the text; '' removes it.
     */
    public function withSystem(string $text): self
    {
        if ($text === '') {
            return self::of(array_diff_key($this->fields, ['system' => true]));
        }
        if (Text::isBlank($text)) {
            throw Text::refusal("withSystem: the text is blank; '' removes the instructions");
        }
        return $this->withField('system', $text);
    }

    /**
     * The request grounded in a Tailored AI: its system prompt applies, and with a knowledge base
     * connected the reply carries citations (RAG).
     */
    public function withTailoredAi(string $id): self
    {
        if (Text::isBlank($id)) {
            throw Text::refusal('withTailoredAi: the id is blank');
        }
        return $this->withField('tailoredAiId', $id);
    }

    /**
     * The request with a reasoning effort. Each model takes a subset, and some none.
     *
     * @param string $level one of `Client::EFFORTS`
     */
    public function withEffort(string $level): self
    {
        if (!\in_array($level, Client::EFFORTS, true)) {
            throw Text::refusal(
                'withEffort: the level is one of ' . implode(', ', Client::EFFORTS) . ', got '
                . Text::shown($level),
            );
        }
        return $this->withField('reasoningEffort', $level);
    }

    /**
     * The request asking for a JSON object as the answer. One of the messages, or the `withSystem`
     * text, must say "JSON". Read the answer with `Reply::parsed`.
     */
    public function withJsonOutput(): self
    {
        return $this->withField('responseFormat', ['type' => 'json_object']);
    }

    /**
     * The body to send: the instructions merged into the first user message, every message checked.
     *
     * @internal
     *
     * @return array{model: string, messages: list<array<array-key, mixed>>, ...}
     */
    public function toWire(): array
    {
        $model = $this->fields['model'] ?? null;
        if (!\is_string($model) || Text::isBlank($model)) {
            throw Text::refusal('chat: the request names no model');
        }
        $messages = [];
        $contents = [];
        foreach ($this->messages() as $i => $message) {
            $role = \is_array($message) ? $message['role'] ?? '' : '';
            if (!\is_array($message) || !\in_array($role, Client::ROLES, true)) {
                throw Text::refusal(
                    "chat: message {$i} has the role " . Text::shown(\is_string($role) ? $role : '')
                    . '; the service takes user and assistant only (use withSystem for instructions)',
                );
            }
            $content = $message['content'] ?? null;
            if (!\is_string($content)) {
                throw Text::refusal(
                    "chat: message {$i}'s content is not text; the service takes plain text only",
                );
            }
            $messages[] = $message;
            $contents[] = $content;
        }
        if (\array_key_exists('system', $this->fields)) {
            $system = $this->fields['system'];
            if (!\is_string($system)) {
                throw Text::refusal("chat: the request's system is not text");
            }
            $contents[] = $system;
            if ($messages !== [] && $messages[0]['role'] === 'user') {
                $messages[0]['content'] = $system . "\n\n" . $contents[0];
            } else {
                array_unshift($messages, ['role' => 'user', 'content' => $system]);
            }
        }
        $format = $this->fields['responseFormat'] ?? null;
        if (\is_array($format) && ($format['type'] ?? null) === 'json_object'
            && !array_any($contents, static fn (string $c): bool => stripos($c, 'json') !== false)) {
            throw Text::refusal(
                'chat: a request for JSON output must say "JSON" in one of its messages',
            );
        }
        $body = array_diff_key($this->fields, ['system' => true]);
        $body['model'] = $model;
        $body['messages'] = $messages;
        return $body;
    }

    /**
     * @return list<mixed>
     */
    private function messages(): array
    {
        $messages = $this->fields['messages'] ?? [];
        return \is_array($messages) ? array_values($messages) : [];
    }

    /**
     * @param array<array-key, mixed> $fields
     */
    private static function of(array $fields): self
    {
        $request = new \ReflectionClass(self::class)->newInstanceWithoutConstructor();
        $request->setFields($fields);
        return $request;
    }

    /**
     * @param array<array-key, mixed> $fields
     */
    private function setFields(array $fields): void
    {
        // @phpstan-ignore property.readOnlyAssignNotInConstructor (called once per object)
        $this->fields = $fields;
    }
}
