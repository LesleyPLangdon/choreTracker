<?php
declare(strict_types=1);

namespace App\Avatar;

/**
 * The avatar catalog (api/data/avatar-catalog.json): every item, price, unlock, color, and pose. It is the only copy;
 * the front end gets it through the API. Adding an item needs new images and one entry there, no code.
 */
final class Catalog
{
    private ?array $data = null;

    public function __construct(private string $file) {}

    public function data(): array
    {
        return $this->data ??= json_decode((string) file_get_contents($this->file), true, 512, JSON_THROW_ON_ERROR);
    }

    public function item(string $key): ?array
    {
        foreach ($this->data()['items'] as $item) {
            if ($item['key'] === $key) {
                return $item;
            }
        }
        return null;
    }

    /** What something is called, for activity lists. */
    public function name(string $key): string
    {
        return $key === 'fantasy' ? 'Fantasy skin' : ($this->item($key)['name'] ?? 'an item');
    }

    public function rankName(int $rank): string
    {
        return $this->data()['ranks'][$rank]['name'] ?? '';
    }

    /** The cheapest and dearest thing for sale, for the parent's guidance line. @return array{min:int,max:int,fantasy:int} */
    public function priceGuide(): array
    {
        $prices = array_column(array_filter($this->data()['items'], fn ($i) => $i['access'] === 'buy'), 'price');
        return ['min' => min($prices), 'max' => max($prices), 'fantasy' => $this->data()['fantasy']['price']];
    }
}
