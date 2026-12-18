<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Application;

use Psalm\LaravelPlugin\Bootstrap\ApplicationInterfaceProvider;
use Psalm\LaravelPlugin\Bootstrap\ApplicationProvider;
use Psalm\Plugin\EventHandler\Event\MethodExistenceProviderEvent;
use Psalm\Plugin\EventHandler\Event\MethodParamsProviderEvent;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\Event\MethodVisibilityProviderEvent;
use Psalm\Plugin\EventHandler\MethodExistenceProviderInterface;
use Psalm\Plugin\EventHandler\MethodParamsProviderInterface;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
use Psalm\Plugin\EventHandler\MethodVisibilityProviderInterface;
use Psalm\Type;

final class OffsetHandler implements
    MethodReturnTypeProviderInterface,
    MethodExistenceProviderInterface,
    MethodVisibilityProviderInterface,
    MethodParamsProviderInterface
{
    /**
     * @return list<class-string>
     * @psalm-pure
     */
    #[\Override]
    public static function getClassLikeNames(): array
    {
        return ApplicationInterfaceProvider::getApplicationInterfaceClassLikes();
    }

    #[\Override]
    public static function getMethodReturnType(MethodReturnTypeProviderEvent $event): ?Type\Union
    {
        $method_name_lowercase = $event->getMethodNameLowercase();
        $source = $event->getSource();

        if ($method_name_lowercase === 'offsetget') {
            // offsetget is an alias for make
            return ContainerResolver::resolvePsalmTypeFromApplicationContainerViaArgs(
                $source->getNodeTypeProvider(),
                $event->getCallArgs(),
                ContainerResolver::offsetGetParameterName(),
                $source->getCodebase(),
            );
        }

        if ($method_name_lowercase === 'offsetset') {
            $fq_classlike_name = $event->getFqClasslikeName();
            return $source->getCodebase()->getMethodReturnType(
                ApplicationProvider::getAppFullyQualifiedClassName() . '::' . $method_name_lowercase,
                $fq_classlike_name,
            );
        }

        return null;
    }

    /**
     * @psalm-pure
     */
    #[\Override]
    public static function doesMethodExist(MethodExistenceProviderEvent $event): ?bool
    {
        return self::isOffsetMethod($event->getMethodNameLowercase()) ? true : null;
    }

    /**
     * @psalm-pure
     */
    #[\Override]
    public static function isMethodVisible(MethodVisibilityProviderEvent $event): ?bool
    {
        return self::isOffsetMethod($event->getMethodNameLowercase()) ? true : null;
    }

    #[\Override]
    public static function getMethodParams(MethodParamsProviderEvent $event): ?array
    {
        $source = $event->getStatementsSource();
        if (!$source instanceof \Psalm\StatementsSource) {
            return null;
        }

        if (!self::isOffsetMethod($event->getMethodNameLowercase())) {
            return null;
        }

        return $source
            ->getCodebase()
            ->getMethodParams(
                ApplicationProvider::getAppFullyQualifiedClassName() . '::' . $event->getMethodNameLowercase(),
            );
    }

    /** @psalm-pure */
    private static function isOffsetMethod(string $methodName): bool
    {
        return \in_array(
            $methodName,
            [
                'offsetget',
                'offsetset',
            ],
            true,
        );
    }
}
