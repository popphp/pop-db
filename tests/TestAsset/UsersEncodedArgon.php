<?php

namespace Pop\Db\Test\TestAsset;

use Pop\Db\Record\Encoded;

class UsersEncodedArgon extends Encoded
{

    protected ?string $table = 'users_encoded';

    /**
     * Password-hashed fields
     * @var array
     */
    protected array $hashFields = ['password'];

    /**
     * Hash algorithm (the value of PASSWORD_ARGON2ID, which is only defined if PHP is built with it)
     * @var string
     */
    protected string $hashAlgorithm = 'argon2id';

    /**
     * Hash options
     * @var array
     */
    protected array $hashOptions = ['memory_cost' => 1024, 'time_cost' => 1, 'threads' => 1];

}
