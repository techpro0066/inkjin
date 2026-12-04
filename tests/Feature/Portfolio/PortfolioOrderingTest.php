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

    public function test_portfolio_orders_by_sort_order_so_recently_added_first(): void
    {
        $olderManual = $this->createPortfolio(1, 'Older manual', 3);
        $olderInstagram = $this->createPortfolio(1, 'Older Instagram', 2, 'older-media');
        $newest = $this->createPortfolio(1, 'Newest piece', 1, 'newer-media');

        $orderedIds = Portfolio::query()
            ->where('user_id', 1)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->pluck('id')
            ->all();

        $this->assertSame([
            $newest->id,
            $olderInstagram->id,
            $olderManual->id,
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
