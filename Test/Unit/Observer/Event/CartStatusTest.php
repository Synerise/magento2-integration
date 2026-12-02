<?php

namespace Synerise\Integration\Test\Unit\Observer\Event;

use Magento\Framework\Event\Observer;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\TestCase;
use Synerise\Integration\Helper\Logger;
use Synerise\Integration\Helper\Tracking\Cookie;
use Synerise\Integration\Helper\Tracking\State;
use Synerise\Integration\MessageQueue\Publisher\Event as EventPublisher;
use Synerise\Integration\Model\Tracking\Config;
use Synerise\Integration\Model\Tracking\ConfigFactory;
use Synerise\Integration\Observer\Event\CartStatus;
use Synerise\Integration\SyneriseApi\Mapper\Event\CartStatus as Mapper;
use Synerise\Integration\SyneriseApi\Sender\Event as EventSender;

class CartStatusTest extends TestCase
{
    public function testMapperErrorIsLoggedAndDoesNotAbortQuoteSave(): void
    {
        $config = $this->createMock(Config::class);
        $config->method('isEventTrackingEnabled')->willReturn(true);
        $configFactory = $this->createMock(ConfigFactory::class);
        $configFactory->method('create')->willReturn($config);

        $cookie = $this->createMock(Cookie::class);
        $cookie->method('getSnrsUuid')->willReturn('cookie-uuid');

        $state = $this->createMock(State::class);
        $state->method('isAdmin')->willReturn(false);

        $error = new \TypeError('mapping failed');
        $mapper = $this->createMock(Mapper::class);
        $mapper->method('prepareRequest')->willThrowException($error);

        $logger = $this->createMock(Logger::class);
        $logger->expects($this->once())->method('error')->with($error);

        $sender = $this->createMock(EventSender::class);
        $sender->expects($this->never())->method('send');
        $publisher = $this->createMock(EventPublisher::class);
        $publisher->expects($this->never())->method('publish');

        $quote = $this->getMockBuilder(Quote::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getStoreId', 'dataHasChangedFor'])
            ->getMock();
        $quote->method('getStoreId')->willReturn(1);
        $quote->method('dataHasChangedFor')->willReturn(false);

        $observer = new CartStatus($configFactory, $cookie, $logger, $state, $mapper, $publisher, $sender);
        $observer->execute(new Observer(['quote' => $quote]));
    }
}
