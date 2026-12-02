<?php

namespace Synerise\Integration\Test\Unit\SyneriseApi\Mapper\Event;

use Magento\Framework\DataObject;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Synerise\Integration\Helper\Product\Price;
use Synerise\Integration\Helper\Tracking\Context;
use Synerise\Integration\Helper\Tracking\UuidGenerator;
use Synerise\Integration\SyneriseApi\Mapper\Event\CartStatus;

class CartStatusTest extends TestCase
{
    /**
     * @var Price|MockObject
     */
    private $priceHelper;

    /**
     * @var CartStatus
     */
    private CartStatus $mapper;

    protected function setUp(): void
    {
        $context = $this->createMock(Context::class);
        $context->method('prepareContextParams')->willReturn([]);
        $context->method('generateEventSalt')->willReturn('salt');
        $context->method('getCurrentTime')->willReturn('2026-11-30T12:00:00.000+00:00');

        $this->priceHelper = $this->createMock(Price::class);

        $this->mapper = new CartStatus($context, $this->priceHelper, new UuidGenerator());
    }

    /**
     * @param mixed $subtotal
     * @param array $totals
     * @return Quote|MockObject
     */
    private function quote($subtotal, array $totals = [], array $items = [], $itemsQty = null): Quote
    {
        $quote = $this->getMockBuilder(Quote::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getStoreId', 'getTotals', 'getAllVisibleItems', 'getItemsQty'])
            ->addMethods(['getSubtotal', 'getCustomerEmail', 'getCustomerId'])
            ->getMock();
        $quote->method('getStoreId')->willReturn(1);
        $quote->method('getSubtotal')->willReturn($subtotal);
        $quote->method('getTotals')->willReturn($totals);
        $quote->method('getAllVisibleItems')->willReturn($items);
        $quote->method('getItemsQty')->willReturn($itemsQty);
        $quote->method('getCustomerEmail')->willReturn(null);
        $quote->method('getCustomerId')->willReturn(null);
        return $quote;
    }

    public function testNullSubtotalWithoutTaxIsZero(): void
    {
        $this->priceHelper->method('includeTax')->willReturn(false);

        $this->assertSame(0.0, $this->mapper->getQuoteSubtotal($this->quote(null), 1));
    }

    public function testNullSubtotalWithTaxAndNoSubtotalTotalIsZero(): void
    {
        $this->priceHelper->method('includeTax')->willReturn(true);

        $this->assertSame(0.0, $this->mapper->getQuoteSubtotal($this->quote(null, []), 1));
    }

    public function testSubtotalWithTaxComesFromTotals(): void
    {
        $this->priceHelper->method('includeTax')->willReturn(true);
        $totals = ['subtotal' => new DataObject(['value' => '123.0000'])];

        $this->assertSame(123.0, $this->mapper->getQuoteSubtotal($this->quote('100.0000', $totals), 1));
    }

    public function testSubtotalWithoutTaxIsCastToFloat(): void
    {
        $this->priceHelper->method('includeTax')->willReturn(false);

        $this->assertSame(100.0, $this->mapper->getQuoteSubtotal($this->quote('100.0000'), 1));
    }

    public function testEmptyUncollectedQuoteBuildsEventWithZeroTotal(): void
    {
        $this->priceHelper->method('includeTax')->willReturn(false);

        $params = $this->mapper->prepareRequest($this->quote(null), 'cookie-uuid')->getParams();

        $this->assertSame([], $params['products']);
        $this->assertSame(0.0, $params['totalAmount']);
        $this->assertSame(0.0, $params['totalQuantity']);
    }

    public function testQuoteAfterLastItemRemovedStillBuildsEvent(): void
    {
        $this->priceHelper->method('includeTax')->willReturn(false);

        $params = $this->mapper->prepareRequest($this->quote(0.0, [], [], 0), 'cookie-uuid')->getParams();

        $this->assertSame([], $params['products']);
        $this->assertSame(0.0, $params['totalAmount']);
        $this->assertSame(0.0, $params['totalQuantity']);
    }
}
