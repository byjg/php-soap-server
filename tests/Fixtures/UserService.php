<?php

namespace Tests\Fixtures;

use ByJG\SoapServer\Attributes\SoapOperation;
use ByJG\SoapServer\Attributes\SoapService;

/**
 * Service taking complex types as parameters
 */
#[SoapService(serviceName: 'UserService', namespace: 'http://example.com/users')]
class UserService
{
    #[SoapOperation(description: 'Creates a user')]
    public function createUser(UserObject $user): string
    {
        return "{$user->username}/{$user->age}/{$user->address->city}";
    }

    #[SoapOperation(description: 'Updates the address of a user')]
    public function updateUserAddress(int $userId, ?AddressObject $address = null): string
    {
        return $address === null ? "$userId: no address" : "$userId: {$address->street}, {$address->city}";
    }
}
