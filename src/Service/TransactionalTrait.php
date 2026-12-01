<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\ConcurrentOperationException;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Runs an operation in a database transaction and takes pessimistic locks.
 *
 * Unlike EntityManager::wrapInTransaction(), a refused operation does not close the entity manager:
 * business rules are checked before any change, so a rollback leaves the managed entities untouched.
 *
 * Lock order, the same everywhere to avoid deadlocks:
 * member → copy (or copies) → reservation queue of the edition → the reservation or transfer concerned.
 *
 * @property EntityManagerInterface $em
 */
trait TransactionalTrait
{
    /**
     * @template T
     *
     * @param callable(): T $operation
     *
     * @return T
     */
    private function transactional(callable $operation): mixed
    {
        $connection = $this->em->getConnection();
        $connection->beginTransaction();

        try {
            $result = $operation();
            $this->em->flush();
            $connection->commit();

            return $result;
        } catch (LockWaitTimeoutException|DeadlockException $e) {
            $this->rollBackQuietly();

            throw new ConcurrentOperationException($e);
        } catch (\Throwable $e) {
            $this->rollBackQuietly();

            throw $e;
        }
    }

    /** SELECT … FOR UPDATE on the entity's row, then reload its state: what follows sees the committed values. */
    private function lock(object $entity): void
    {
        $this->em->refresh($entity, LockMode::PESSIMISTIC_WRITE);
    }

    private function rollBackQuietly(): void
    {
        $connection = $this->em->getConnection();
        if ($connection->isTransactionActive()) {
            $connection->rollBack();
        }
    }
}
