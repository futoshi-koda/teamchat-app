<?php

namespace Database\Factories;

use App\Models\Channel;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Message>
 */
class MessageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'channel_id' => Channel::factory(),
            'parent_id' => null,
            'user_id' => User::factory(),
            'body' => fake()->realText(40),
            'is_edited' => false,
            'created_at' => now(),
        ];
    }

    /** 返信にする（チャンネルは元メッセージと同じ。data.md 2-5） */
    public function replyTo(Message $parent): static
    {
        return $this->state([
            'channel_id' => $parent->channel_id,
            'parent_id' => $parent->id,
        ]);
    }

    /** 削除済み。本文は NULL、deleted_at は同時に入れる（CHECK 制約。data.md 2-4） */
    public function deleted(): static
    {
        return $this->state(fn () => [
            'body' => null,
            'deleted_at' => now(),
        ]);
    }
}
