<?php

namespace Tests\Feature;

use App\Models\InventoryAllocation;
use App\Models\InventoryReceipt;
use App\Models\PickTicket;
use App\Models\PickTicketItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleRoom;
use App\Services\PickTicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PickTicketService::syncQuantitiesFromSale() must never raise an allocated
 * line above its allocation (live Sale #113: PT asked for 16 against a sale
 * qty of 14).
 */
class PickTicketSyncQuantitiesTest extends TestCase
{
    use RefreshDatabase;

    private Sale $sale;
    private SaleItem $saleItem;
    private PickTicket $pickTicket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sale = Sale::create(['status' => 'approved']);
        $room = SaleRoom::create(['sale_id' => $this->sale->id, 'room_name' => 'Main']);
        $this->saleItem = SaleItem::create([
            'sale_id'      => $this->sale->id,
            'sale_room_id' => $room->id,
            'item_type'    => 'material',
            'quantity'     => 14,
        ]);
        $this->pickTicket = PickTicket::create(['sale_id' => $this->sale->id, 'status' => 'pending']);
    }

    private function allocation(float $qty): InventoryAllocation
    {
        $receipt = InventoryReceipt::create([
            'item_name'         => 'Adhesive',
            'quantity_received' => $qty,
            'received_date'     => now()->toDateString(),
        ]);

        return InventoryAllocation::create([
            'inventory_receipt_id' => $receipt->id,
            'sale_id'              => $this->sale->id,
            'sale_item_id'         => $this->saleItem->id,
            'quantity'             => $qty,
        ]);
    }

    private function line(float $qty, ?InventoryAllocation $allocation = null, float $delivered = 0, ?PickTicket $pt = null): PickTicketItem
    {
        return PickTicketItem::create([
            'pick_ticket_id'          => ($pt ?? $this->pickTicket)->id,
            'sale_item_id'            => $this->saleItem->id,
            'inventory_allocation_id' => $allocation?->id,
            'item_name'               => 'Adhesive',
            'quantity'                => $qty,
            'delivered_qty'           => $delivered,
        ]);
    }

    private function setSaleQty(float $qty): void
    {
        $this->saleItem->update(['quantity' => $qty, 'order_qty' => null]);
    }

    private function sync(): void
    {
        app(PickTicketService::class)->syncQuantitiesFromSale($this->sale->fresh());
    }

    public function test_allocated_line_is_not_raised_above_its_allocation(): void
    {
        $line = $this->line(12, $this->allocation(12));
        $this->setSaleQty(14);

        $this->sync();

        $this->assertEquals(12, (float) $line->fresh()->quantity);
    }

    public function test_allocated_line_follows_a_lowered_sale_qty(): void
    {
        $line = $this->line(12, $this->allocation(12));
        $this->setSaleQty(10);

        $this->sync();

        $this->assertEquals(10, (float) $line->fresh()->quantity);
    }

    public function test_placeholder_line_follows_the_sale_qty_up(): void
    {
        $line = $this->line(10);
        $this->setSaleQty(14);

        $this->sync();

        $this->assertEquals(14, (float) $line->fresh()->quantity);
    }

    public function test_line_is_never_set_below_delivered_qty(): void
    {
        $this->pickTicket->update(['status' => 'partially_delivered']);
        $line = $this->line(14, $this->allocation(14), 12);
        $this->setSaleQty(8);

        $this->sync();

        $this->assertEquals(12, (float) $line->fresh()->quantity);
    }

    public function test_two_lines_for_the_same_sale_item_are_left_alone(): void
    {
        $first  = $this->line(12, $this->allocation(12));
        $second = $this->line(2, $this->allocation(2));
        $this->setSaleQty(20);

        $this->sync();

        $this->assertEquals(12, (float) $first->fresh()->quantity);
        $this->assertEquals(2, (float) $second->fresh()->quantity);
    }
}
