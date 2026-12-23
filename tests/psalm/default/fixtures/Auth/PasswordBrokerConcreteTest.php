<?php declare(strict_types=1);

// Password::broker() / PasswordBrokerManager::broker() are narrowed to the concrete
// PasswordBroker, so concrete-only methods (createToken, deleteToken, tokenExists,
// getRepository, getTimebox, getUser) resolve without errors.

$_broker = \Illuminate\Support\Facades\Password::broker();
                                                                                   

// Root alias — a separate class from the canonical facade FQCN in Psalm's eyes.
$_brokerAlias = \Password::broker(); \Psalm\Testing\assertType('\\Illuminate\\Auth\\Passwords\\PasswordBroker', $_broker);
                                                                                        

function _diManager(\Illuminate\Auth\Passwords\PasswordBrokerManager $manager): void {
    $_managerBroker = $manager->broker();
                                                                                              

    $_managerNamedBroker = $manager->broker('users'); \Psalm\Testing\assertType('\\Illuminate\\Auth\\Passwords\\PasswordBroker', $_managerBroker);
                                                                                                    \Psalm\Testing\assertType('\\Illuminate\\Auth\\Passwords\\PasswordBroker', $_managerNamedBroker);
} \Psalm\Testing\assertType('\\Illuminate\\Auth\\Passwords\\PasswordBroker', $_brokerAlias);

function _concreteOnlyMethods(\Illuminate\Contracts\Auth\CanResetPassword $user): void {
    $_token = \Illuminate\Support\Facades\Password::broker()->createToken($user);
                                                   

    \Illuminate\Support\Facades\Password::broker()->deleteToken($user); \Psalm\Testing\assertType('string', $_token);

    $_exists = \Illuminate\Support\Facades\Password::broker()->tokenExists($user, 'some-token');
                                                  

    $_repository = \Illuminate\Support\Facades\Password::broker()->getRepository(); \Psalm\Testing\assertType('bool', $_exists);
                                                                                                     

    $_timebox = \Illuminate\Support\Facades\Password::broker()->getTimebox(); \Psalm\Testing\assertType('\\Illuminate\\Auth\\Passwords\\TokenRepositoryInterface', $_repository);
                                                                          

    $_foundUser = \Illuminate\Support\Facades\Password::broker()->getUser([]); \Psalm\Testing\assertType('\\Illuminate\\Support\\Timebox', $_timebox);
                                                                                                  \Psalm\Testing\assertType('\\Illuminate\\Contracts\\Auth\\CanResetPassword|null', $_foundUser);
}
?>
