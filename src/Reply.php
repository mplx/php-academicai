<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

namespace Mplx\Academicai;

use Mplx\Academicai\Exception\AcademicaiException;
use Mplx\Academicai\Exception\LimitException;
use Mplx\Academicai\Internal\Json;
use Mplx\Academicai\Internal\Text;

/**
 * The answer to a chat.
 */
final readonly class Reply implements \JsonSerializable
{
    private \stdClass $data;

    /**
     * @param array<array-key, mixed>|\stdClass $data the reply's `data`: `model`, `role`,
     *   `content`, `finishReason`, `usage`, and `citations` in RAG mode
     */
    public function __construct(array|\stdClass $data)
    {
        $objects = Json::toObjects($data);
        $this->data = $objects instanceof \stdClass ? $objects : (object) $objects;
    }

    /**
     * The reply's `data` as the service sent it.
     *
     * @return array<array-key, mixed>
     */
    public function toArray(): array
    {
        return (array) Json::toArrays($this->data);
    }

    public function jsonSerialize(): \stdClass
    {
        return $this->data;
    }

    /** The answer's text, '' when the service sent none. */
    public function text(): string
    {
        return Json::textAt($this->data, '/content', 'text');
    }

    /**
     * Why the model stopped: `stop`, or a running out of tokens (`length`, or `MAX_TOKENS` from
     * some models); '' when the service does not say.
     */
    public function finishReason(): string
    {
        return Json::textAt($this->data, '/finishReason', 'finishReason');
    }

    /** A warning the service attached to the answer, '' for none. */
    public function warning(): string
    {
        return Json::textAt($this->data, '/warning', 'warning');
    }

    /** The tokens the request used, 0 where the service does not say. */
    public function usage(): Usage
    {
        $prompt = Json::intAt($this->data, '/usage/promptTokens', 'usage');
        $completion = Json::intAt($this->data, '/usage/completionTokens', 'usage');
        $total = Json::intAt($this->data, '/usage/totalTokens', 'usage');
        if (Json::isUnset($this->data, '/usage/totalTokens')) {
            $total = $prompt + $completion;
        }
        return new Usage($prompt, $completion, $total);
    }

    /**
     * The knowledge-base passages the answer drew on, empty outside RAG mode.
     *
     * @return list<Citation>
     */
    public function citations(): array
    {
        $what = 'citations';
        $out = [];
        foreach (Json::optionalListAt($this->data, '/citations', $what) as $i => $c) {
            if (!$c instanceof \stdClass) {
                throw Text::refusal("{$what}: citation {$i} is not an object");
            }
            $out[] = new Citation(
                index: Json::intAt($c, '/index', $what),
                sourceType: Json::textAt($c, '/sourceType', $what),
                documentId: Json::textAt($c, '/source/documentId', $what),
                documentName: Json::textAt($c, '/source/documentName', $what),
                knowledgeBaseId: Json::textAt($c, '/source/knowledgeBaseId', $what),
                pageContent: Json::textAt($c, '/source/pageContent', $what),
                pageNumber: Json::intAt($c, '/source/pageNumber', $what),
            );
        }
        return $out;
    }

    /**
     * The answer to a request with `withJsonOutput`, decoded, its objects as arrays.
     *
     * @throws AcademicaiException when the model ran out of tokens, so the JSON is cut off, or the
     *   text is not JSON
     * @throws LimitException when the JSON nests too deep
     */
    public function parsed(): mixed
    {
        $reason = $this->finishReason();
        if ($reason === 'length' || strtoupper($reason) === 'MAX_TOKENS') {
            throw Text::refusal(
                'parsed: the model ran out of tokens (finishReason ' . Text::shown($reason)
                . '); the JSON is cut off',
            );
        }
        try {
            return Json::toArrays(Json::decode($this->text()));
        } catch (\JsonException) {
            throw Text::refusal('parsed: the answer is not JSON: ' . Text::shown($this->text()));
        }
    }
}
