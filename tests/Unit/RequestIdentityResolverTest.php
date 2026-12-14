<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Test\Unit;

use Cake\ORM\Entity;
use Crustum\AiObservability\Support\RequestIdentityResolver;
use Crustum\AiObservability\Test\Support\AiObservabilityTestCase;
use Crustum\AiObservability\Test\Support\FakeIdentity;
use Crustum\AiObservability\Test\Support\FakeThrowingIdentity;
use stdClass;

/**
 * RequestIdentityResolverTest
 *
 * Covers duck-typed identity resolution: int and UUID identifiers, table
 * class types, composite identifiers, and the absence of identity.
 */
final class RequestIdentityResolverTest extends AiObservabilityTestCase
{
    /**
     * Test that an int identifier with an entity resolves id and table class.
     *
     * @return void
     */
    public function testResolvesIntIdentifierWithTableClass(): void
    {
        $entity = new Entity(['id' => 7])->setSource('Users');
        $resolved = new RequestIdentityResolver()->resolve(
            new FakeIdentity(7, $entity),
        );

        $this->assertSame('7', $resolved['user_id']);
        $this->assertSame('Users', $resolved['user_type']);
    }

    /**
     * Test that a UUID string identifier resolves without a table class.
     *
     * @return void
     */
    public function testResolvesUuidIdentifier(): void
    {
        $uuid = '7e42ea33-fdf2-400f-900a-2490bc0058f4';
        $resolved = new RequestIdentityResolver()->resolve(
            new FakeIdentity($uuid),
        );

        $this->assertSame($uuid, $resolved['user_id']);
        $this->assertSame('FakeIdentity', $resolved['user_type']);
    }

    /**
     * Test that a composite identifier resolves to JSON.
     *
     * @return void
     */
    public function testResolvesCompositeIdentifierToJson(): void
    {
        $resolved = new RequestIdentityResolver()->resolve(
            new FakeIdentity(['tenant' => 'acme', 'id' => 3]),
        );

        $this->assertSame('{"tenant":"acme","id":3}', $resolved['user_id']);
    }

    /**
     * Test that missing, empty, and foreign identities resolve to nulls.
     *
     * @return void
     */
    public function testResolvesAbsenceToNulls(): void
    {
        $resolver = new RequestIdentityResolver();

        $this->assertSame(['user_id' => null, 'user_type' => null], $resolver->resolve(null));
        $this->assertSame(['user_id' => null, 'user_type' => null], $resolver->resolve(new stdClass()));
        $this->assertSame(['user_id' => null, 'user_type' => null], $resolver->resolve(new FakeIdentity('')));
        $this->assertSame(['user_id' => null, 'user_type' => null], $resolver->resolve(new FakeIdentity(null)));
        $this->assertSame(['user_id' => null, 'user_type' => null], $resolver->resolve(new FakeThrowingIdentity()));
    }
}
