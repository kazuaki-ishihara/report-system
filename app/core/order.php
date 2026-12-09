<?php

declare(strict_types=1);

function order_swapped(array $orderedIdList, int $targetId, string $direction): ?array
{
    $orderedIdList = array_values(array_map('intval', $orderedIdList));
    $position = array_search($targetId, $orderedIdList, true);
    if ($position === false) {
        return null;
    }
    $swapPosition = $direction === ORDER_DIRECTION_UP ? $position - 1 : $position + 1;
    if (!isset($orderedIdList[$swapPosition])) {
        return null;
    }
    [$orderedIdList[$position], $orderedIdList[$swapPosition]] = [$orderedIdList[$swapPosition], $orderedIdList[$position]];
    return $orderedIdList;
}

function order_save(array $orderedIdList, callable $saveSortOrder): void
{
    tx(function () use ($orderedIdList, $saveSortOrder): void {
        foreach (array_values($orderedIdList) as $orderIndex => $orderedId) {
            $saveSortOrder((int) $orderedId, ($orderIndex + 1) * SORT_ORDER_STEP);
        }
    });
}

function order_move(array $orderedIdList, int $targetId, string $direction, callable $saveSortOrder): bool
{
    $swappedIdList = order_swapped($orderedIdList, $targetId, $direction);
    if ($swappedIdList === null) {
        return false;
    }
    order_save($swappedIdList, $saveSortOrder);
    return true;
}

function order_next($lastSortOrder): int
{
    return (int) ($lastSortOrder ?? 0) + SORT_ORDER_STEP;
}
