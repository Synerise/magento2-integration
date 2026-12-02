<?php

namespace Synerise\Integration\Test\Unit;

use Magento\Catalog\Model\ResourceModel\Product\Website\Link;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Event\Observer;
use Magento\Framework\Logger\Monolog;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\InventoryCatalogApi\Model\GetProductIdsBySkusInterface;
use Magento\InventoryIndexer\Model\Queue\UpdateIndexSalabilityStatus;
use Magento\Sales\Model\Order;
use Magento\Store\Model\StoreManagerInterface;
use Monolog\Handler\TestHandler;
use PHPUnit\Framework\TestCase;
use Synerise\Integration\Helper\Logger;
use Synerise\Integration\Helper\Tracking\State;
use Synerise\Integration\Model\Synchronization\Config as SynchronizationConfig;
use Synerise\Integration\Model\Tracking\ConfigFactory;
use Synerise\Integration\Observer\Data\OrderSave;
use Synerise\Integration\Observer\Event\CustomerLogin;
use Synerise\Integration\Observer\Event\WishlistRemoveProduct;
use Synerise\Integration\Plugin\ProductIndexSalability;

class ThrowableHandlingTest extends TestCase
{
    /**
     * @var ObjectManager
     */
    private ObjectManager $objectManager;

    /**
     * @var TestHandler
     */
    private TestHandler $logHandler;

    /**
     * @var Logger
     */
    private Logger $loggerHelper;

    protected function setUp(): void
    {
        $this->objectManager = new ObjectManager($this);
        $this->logHandler = new TestHandler();
        $this->loggerHelper = new Logger(
            new Monolog('main', [$this->logHandler]),
            $this->createMock(ScopeConfigInterface::class)
        );
    }

    private function configFactoryThrowing(\Throwable $error): ConfigFactory
    {
        $configFactory = $this->createMock(ConfigFactory::class);
        $configFactory->method('create')->willThrowException($error);
        return $configFactory;
    }

    private function storefront(): State
    {
        $state = $this->createMock(State::class);
        $state->method('isAdmin')->willReturn(false);
        return $state;
    }

    private function assertErrorLogged(string $class, string $message): void
    {
        $this->assertTrue($this->logHandler->hasErrorRecords(), 'nothing logged at ERROR level');
        $this->assertTrue($this->logHandler->hasErrorThatContains($class));
        $this->assertTrue($this->logHandler->hasErrorThatContains($message));
    }

    public function testOrderSaveCommitObserverLogsError(): void
    {
        $order = $this->getMockBuilder(Order::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getStoreId'])
            ->getMock();
        $order->method('getStoreId')->willReturn(1);

        /** @var OrderSave $observer */
        $observer = $this->objectManager->getObject(OrderSave::class, [
            'configFactory' => $this->configFactoryThrowing(new \TypeError('order mapping failed')),
            'loggerHelper' => $this->loggerHelper,
        ]);
        $observer->execute(new Observer(['event' => new DataObject(['order' => $order])]));

        $this->assertErrorLogged('TypeError', 'order mapping failed');
    }

    public function testCustomerLoginObserverLogsError(): void
    {
        /** @var CustomerLogin $observer */
        $observer = $this->objectManager->getObject(CustomerLogin::class, [
            'configFactory' => $this->configFactoryThrowing(new \Error('Call to a member function x() on null')),
            'loggerHelper' => $this->loggerHelper,
            'stateHelper' => $this->storefront(),
        ]);
        $customer = new DataObject(['store_id' => 1, 'email' => 'customer@example.com']);
        $observer->execute(new Observer(['event' => new DataObject(['customer' => $customer])]));

        $this->assertErrorLogged('Error', 'Call to a member function x() on null');
    }

    public function testWishlistRemoveObserverInsideDeleteTransactionLogsError(): void
    {
        /** @var WishlistRemoveProduct $observer */
        $observer = $this->objectManager->getObject(WishlistRemoveProduct::class, [
            'configFactory' => $this->configFactoryThrowing(new \TypeError('wishlist mapping failed')),
            'loggerHelper' => $this->loggerHelper,
            'stateHelper' => $this->storefront(),
        ]);
        $observer->execute(new Observer(['item' => new DataObject(['store_id' => 1])]));

        $this->assertErrorLogged('TypeError', 'wishlist mapping failed');
    }

    public function testIndexerPluginLogsErrorAndReturnsResult(): void
    {
        $synchronizationConfig = $this->createMock(SynchronizationConfig::class);
        $synchronizationConfig->method('isModelEnabled')->willReturn(true);
        $getProductIdsBySkus = $this->createMock(GetProductIdsBySkusInterface::class);
        $getProductIdsBySkus->method('execute')->willReturn(['sku-1' => 5]);
        $productWebsiteLink = $this->createMock(Link::class);
        $productWebsiteLink->method('getWebsiteIdsByProductId')->willReturn([1]);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getWebsite')->willThrowException(new \TypeError('website lookup failed'));

        /** @var ProductIndexSalability $plugin */
        $plugin = $this->objectManager->getObject(ProductIndexSalability::class, [
            'storeManager' => $storeManager,
            'productWebsiteLink' => $productWebsiteLink,
            'getProductIdsBySkus' => $getProductIdsBySkus,
            'synchronizationConfig' => $synchronizationConfig,
            'loggerHelper' => $this->loggerHelper,
        ]);
        $skusAffected = ['sku-1' => true];

        $this->assertSame(
            $skusAffected,
            $plugin->afterExecute($this->createMock(UpdateIndexSalabilityStatus::class), $skusAffected)
        );
        $this->assertErrorLogged('TypeError', 'website lookup failed');
    }
}
