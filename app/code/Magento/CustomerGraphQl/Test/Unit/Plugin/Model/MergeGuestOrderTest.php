<?php
/**
 * Copyright 2025 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CustomerGraphQl\Test\Unit\Plugin\Model;

use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\AccountManagement;
use Magento\CustomerGraphQl\Model\GetGuestOrdersByEmail;
use Magento\CustomerGraphQl\Plugin\Model\MergeGuestOrder;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderSearchResultInterface;
use Magento\Sales\Model\Order\CustomerAssignment;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class MergeGuestOrderTest extends TestCase
{
    private const XML_PATH_MERGE_WITHOUT_CONFIRMATION =
        'customer/create_account/graphql_merge_guest_orders_without_confirmation';

    private const WEBSITE_ID = 3;

    /**
     * @var GetGuestOrdersByEmail|MockObject
     */
    private GetGuestOrdersByEmail $getGuestOrdersByEmail;

    /**
     * @var CustomerAssignment|MockObject
     */
    private CustomerAssignment $customerAssignment;

    /**
     * @var ScopeConfigInterface|MockObject
     */
    private ScopeConfigInterface $scopeConfig;

    /**
     * @var AccountManagement|MockObject
     */
    private AccountManagement $subject;

    /**
     * @var MergeGuestOrder
     */
    private MergeGuestOrder $mergeGuestOrder;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        $this->customerAssignment = $this->createMock(CustomerAssignment::class);
        $this->getGuestOrdersByEmail = $this->createMock(GetGuestOrdersByEmail::class);
        $this->scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $this->subject = $this->createMock(AccountManagement::class);
        $this->mergeGuestOrder = new MergeGuestOrder(
            $this->getGuestOrdersByEmail,
            $this->customerAssignment,
            $this->scopeConfig
        );
        parent::setUp();
    }

    /**
     * The customer has not proven yet that they own the email address, orders are assigned after confirmation.
     *
     * @return void
     * @throws Exception
     */
    public function testAfterCreateAccountDoesNotAssignGuestOrdersWhileConfirmationIsPending(): void
    {
        $customer = $this->createCustomer('confirmation-key');
        $this->scopeConfig->method('isSetFlag')->willReturn(true);

        $this->getGuestOrdersByEmail->expects($this->never())->method('execute');
        $this->customerAssignment->expects($this->never())->method('execute');

        $this->assertSame($customer, $this->mergeGuestOrder->afterCreateAccount($this->subject, $customer));
    }

    /**
     * Without email confirmation nothing proves that the customer owns the email address.
     *
     * @return void
     * @throws Exception
     */
    public function testAfterCreateAccountDoesNotAssignGuestOrdersWithoutConfirmationByDefault(): void
    {
        $customer = $this->createCustomer(null);
        $this->scopeConfig->method('isSetFlag')->willReturn(false);

        $this->getGuestOrdersByEmail->expects($this->never())->method('execute');
        $this->customerAssignment->expects($this->never())->method('execute');

        $this->assertSame($customer, $this->mergeGuestOrder->afterCreateAccount($this->subject, $customer));
    }

    /**
     * @return void
     * @throws Exception
     */
    public function testAfterCreateAccountAssignsGuestOrdersWhenAllowedWithoutConfirmation(): void
    {
        $customer = $this->createCustomer(null);
        $this->scopeConfig->expects($this->once())
            ->method('isSetFlag')
            ->with(self::XML_PATH_MERGE_WITHOUT_CONFIRMATION, ScopeInterface::SCOPE_WEBSITE, self::WEBSITE_ID)
            ->willReturn(true);
        $order = $this->expectGuestOrdersOf($customer);

        $this->customerAssignment->expects($this->once())->method('execute')->with($order, $customer);

        $this->assertSame($customer, $this->mergeGuestOrder->afterCreateAccount($this->subject, $customer));
    }

    /**
     * Confirming the account proves that the customer owns the email address.
     *
     * @return void
     * @throws Exception
     */
    public function testAfterActivateAssignsGuestOrders(): void
    {
        $customer = $this->createCustomer(null);
        $this->scopeConfig->method('isSetFlag')->willReturn(false);
        $order = $this->expectGuestOrdersOf($customer);

        $this->customerAssignment->expects($this->once())->method('execute')->with($order, $customer);

        $this->assertSame($customer, $this->mergeGuestOrder->afterActivate($this->subject, $customer));
    }

    /**
     * @param string|null $confirmation
     * @return CustomerInterface|MockObject
     * @throws Exception
     */
    private function createCustomer(?string $confirmation): CustomerInterface
    {
        $customer = $this->createMock(CustomerInterface::class);
        $customer->method('getConfirmation')->willReturn($confirmation);
        $customer->method('getWebsiteId')->willReturn(self::WEBSITE_ID);

        return $customer;
    }

    /**
     * @param CustomerInterface $customer
     * @return OrderInterface|MockObject
     * @throws Exception
     */
    private function expectGuestOrdersOf(CustomerInterface $customer): OrderInterface
    {
        $order = $this->createMock(OrderInterface::class);
        $result = $this->createMock(OrderSearchResultInterface::class);
        $result->method('getItems')->willReturn([$order]);
        $this->getGuestOrdersByEmail->expects($this->once())
            ->method('execute')
            ->with($customer)
            ->willReturn($result);

        return $order;
    }
}
