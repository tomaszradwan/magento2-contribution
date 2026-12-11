<?php
/**
 * Copyright 2024 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CustomerGraphQl\Plugin\Model;

use Magento\Customer\Model\AccountManagement;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ObjectManager;
use Magento\Sales\Model\Order\CustomerAssignment;
use Magento\CustomerGraphQl\Model\GetGuestOrdersByEmail;
use Magento\Store\Model\ScopeInterface;

/**
 * Assign guest orders to a customer account once the customer has proven that they own the email address
 */
class MergeGuestOrder
{
    /**
     * Config path of the flag that allows assigning guest orders to new accounts without email confirmation
     */
    private const XML_PATH_MERGE_WITHOUT_CONFIRMATION =
        'customer/create_account/graphql_merge_guest_orders_without_confirmation';

    /**
     * @var ScopeConfigInterface
     */
    private readonly ScopeConfigInterface $scopeConfig;

    /**
     * @param GetGuestOrdersByEmail $getGuestOrdersByEmail
     * @param CustomerAssignment $customerAssignment
     * @param ScopeConfigInterface|null $scopeConfig
     */
    public function __construct(
        private readonly GetGuestOrdersByEmail $getGuestOrdersByEmail,
        private readonly CustomerAssignment $customerAssignment,
        ?ScopeConfigInterface $scopeConfig = null
    ) {
        $this->scopeConfig = $scopeConfig ?? ObjectManager::getInstance()->get(ScopeConfigInterface::class);
    }

    /**
     * Merge guest customer orders after signup
     *
     * Accounts that require email confirmation get the orders after the confirmation. Accounts that do not
     * require it get the orders only if it is allowed in the configuration, because nothing proves that
     * the customer owns the email address.
     *
     * @param AccountManagement $subject
     * @param CustomerInterface $customer
     * @return CustomerInterface
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterCreateAccount(AccountManagement $subject, CustomerInterface $customer)
    {
        if (!$customer->getConfirmation() && $this->isMergeWithoutConfirmationAllowed($customer)) {
            $this->mergeGuestOrders($customer);
        }
        return $customer;
    }

    /**
     * Merge guest customer orders after the account has been confirmed
     *
     * @param AccountManagement $subject
     * @param CustomerInterface $customer
     * @return CustomerInterface
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterActivate(AccountManagement $subject, CustomerInterface $customer)
    {
        $this->mergeGuestOrders($customer);
        return $customer;
    }

    /**
     * Check whether guest orders may be assigned to an account that does not require email confirmation
     *
     * @param CustomerInterface $customer
     * @return bool
     */
    private function isMergeWithoutConfirmationAllowed(CustomerInterface $customer): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_MERGE_WITHOUT_CONFIRMATION,
            ScopeInterface::SCOPE_WEBSITE,
            $customer->getWebsiteId()
        );
    }

    /**
     * Assign guest orders placed with the customer email address to the customer
     *
     * @param CustomerInterface $customer
     * @return void
     */
    private function mergeGuestOrders(CustomerInterface $customer): void
    {
        $searchResult = $this->getGuestOrdersByEmail->execute($customer);
        foreach ($searchResult->getItems() as $order) {
            $this->customerAssignment->execute($order, $customer);
        }
    }
}
