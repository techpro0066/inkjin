<?php

namespace Tests\Feature\Portfolio;

use App\Models\Portfolio;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PortfolioOrderingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('portfolios', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('title');
            $table->text('description');
            $table->boolean('is_active');
            $table->boolean('is_deleted')->default(false);
            $table->string('image');
            $table->string('primary_style');
            $table->json('other_styles');
            $table->string('color');
            $table->json('tags');
            $table->unsignedInteger('sort_order');
            $table->string('instagram_media_id')->nullable();
            $table->string('instagram_media_type')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('portfolios');

        parent::tearDown();
    }

    public function test_instagram_imports_are_first_newest_first_without_reordering_manual_work(): void
    {
        $manualFirst = $this->createPortfolio(1, 'Manual first', 2);
        $instagramOlder = $this->createPortfolio(1, 'Instagram older', 9, 'older-media');
        $manualSecond = $this->createPortfolio(1, 'Manual second', 5);
        $instagramNewer = $this->createPortfolio(1, 'Instagram newer', 12, 'newer-media');

        $orderedIds = Portfolio::query()
            ->where('user_id', 1)
            ->instagramFirst()
            ->pluck('id')
            ->all();

        $this->assertSame([
            $instagramNewer->id,
            $instagramOlder->id,
            $manualFirst->id,
            $manualSecond->id,
        ], $orderedIds);
    }

    private function createPortfolio(int $userId, string $title, int $sortOrder, ?string $instagramMediaId = null): Portfolio
    {
        return Portfolio::query()->create([
            'user_id' => $userId,
            'title' => $title,
            'description' => '',
            'is_active' => true,
            'image' => 'uploads/portfolios/test.jpg',
            'primary_style' => 'Traditional',
            'other_styles' => [],
            'color' => 'both',
            'tags' => [],
            'sort_order' => $sortOrder,
            'instagram_media_id' => $instagramMediaId,
        ]);
    }
}
