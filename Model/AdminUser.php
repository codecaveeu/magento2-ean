<?php
declare(strict_types=1);

namespace CodeCave\EAN\Model;

use CodeCave\EAN\Exception\RefusalException;
use Magento\User\Model\ResourceModel\User as UserResource;
use Magento\User\Model\UserFactory;

class AdminUser
{
    /**
     * @param UserFactory $userFactory
     * @param UserResource $userResource
     */
    public function __construct(
        private readonly UserFactory $userFactory,
        private readonly UserResource $userResource
    ) {
    }

    /**
     * Name of the active admin user who acts
     *
     * @param int $adminUserId
     * @return string
     * @throws RefusalException
     */
    public function name(int $adminUserId): string
    {
        $user = $this->userFactory->create();
        if ($adminUserId > 0) {
            $this->userResource->load($user, $adminUserId);
        }
        if (!$user->getId() || !$user->getIsActive()) {
            throw new RefusalException(__('No active admin user has id %1.', $adminUserId));
        }

        return (string) $user->getUserName();
    }
}
