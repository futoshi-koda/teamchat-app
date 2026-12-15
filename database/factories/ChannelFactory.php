<?php

namespace Database\Factories;

use App\Models\Channel;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Channel>
 */
class ChannelFactory extends Factory
{
    /**
     * 既定は公開チャンネル。プライベートは private() で作る（作成者をメンバーに入れるのは、画面の作成処理の仕事）。
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'description' => null,
            'visibility' => Channel::PUBLIC,
            'created_by' => User::factory(),
        ];
    }

    public function private(): static
    {
        return $this->state(['visibility' => Channel::PRIVATE]);
    }
}
