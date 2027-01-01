/**
 * Recursive helpers for designer templates. Top-level blocks live in
 * `elements`; a `columns` block stores child block arrays in `columns`.
 */
export function flattenBlocks(blocks, depth = 0, parentId = null) {
    const result = [];
    for (const block of blocks || []) {
        result.push({ element: block, depth, parentId });
        if (block.type === "columns" && Array.isArray(block.columns)) {
            block.columns.forEach((cell, columnIndex) => {
                for (const child of cell || []) {
                    result.push({
                        element: child,
                        depth: depth + 1,
                        parentId: block.id,
                        columnIndex,
                    });
                }
            });
        }
    }
    return result;
}

export function findBlockLocation(blocks, id) {
    for (let index = 0; index < (blocks || []).length; index += 1) {
        const block = blocks[index];
        if (block.id === id) {
            return { block, siblings: blocks, index };
        }
        if (block.type === "columns" && Array.isArray(block.columns)) {
            for (let c = 0; c < block.columns.length; c += 1) {
                const found = findBlockLocation(block.columns[c], id);
                if (found) return found;
            }
        }
    }
    return null;
}

export function findBlock(blocks, id) {
    return findBlockLocation(blocks, id)?.block ?? null;
}

export function updateBlockInTree(blocks, id, updater) {
    return (blocks || []).map((block) => {
        if (block.id === id) {
            return updater(block);
        }
        if (block.type === "columns" && Array.isArray(block.columns)) {
            return {
                ...block,
                columns: block.columns.map((cell) =>
                    updateBlockInTree(cell, id, updater)
                ),
            };
        }
        return block;
    });
}

export function removeBlockFromTree(blocks, id) {
    let removed = null;

    const walk = (list) => {
        const next = [];
        for (const block of list || []) {
            if (block.id === id) {
                removed = block;
                continue;
            }
            if (block.type === "columns" && Array.isArray(block.columns)) {
                next.push({
                    ...block,
                    columns: block.columns.map((cell) => walk(cell)),
                });
            } else {
                next.push(block);
            }
        }
        return next;
    };

    const nextBlocks = walk(blocks);
    return { blocks: nextBlocks, removed };
}

export function insertAfterBlock(blocks, id, newBlock) {
    let inserted = false;

    const walk = (list) => {
        const next = [];
        for (const block of list || []) {
            if (!inserted && block.id === id) {
                next.push(block, newBlock);
                inserted = true;
                continue;
            }
            if (block.type === "columns" && Array.isArray(block.columns)) {
                next.push({
                    ...block,
                    columns: block.columns.map((cell) => walk(cell)),
                });
            } else {
                next.push(block);
            }
        }
        return next;
    };

    const nextBlocks = walk(blocks);
    if (!inserted) return { blocks: blocks, inserted: false };
    return { blocks: nextBlocks, inserted: true };
}

export function updateBlockSiblings(blocks, id, updater) {
    for (let index = 0; index < (blocks || []).length; index += 1) {
        const block = blocks[index];
        if (block.id === id) {
            const nextSiblings = updater([...blocks], index);
            if (nextSiblings) return nextSiblings;
            return blocks;
        }
        if (block.type === "columns" && Array.isArray(block.columns)) {
            let changed = false;
            const nextColumns = block.columns.map((cell) => {
                const nextCell = updateBlockSiblings(cell, id, updater);
                if (nextCell !== cell) changed = true;
                return nextCell;
            });
            if (changed) {
                return blocks.map((item, i) =>
                    i === index ? { ...item, columns: nextColumns } : item
                );
            }
        }
    }
    return blocks;
}

export function moveBlockInSiblings(blocks, id, direction) {
    return updateBlockSiblings(blocks, id, (siblings, index) => {
        const target = index + direction;
        if (target < 0 || target >= siblings.length) return null;
        const next = [...siblings];
        const [item] = next.splice(index, 1);
        next.splice(target, 0, item);
        return next;
    });
}

export function appendToColumn(blocks, containerId, columnIndex, block) {
    return updateBlockInTree(blocks, containerId, (container) => {
        const columns = Array.isArray(container.columns)
            ? container.columns.map((cell) => [...(cell || [])])
            : [];
        while (columns.length <= columnIndex) columns.push([]);
        columns[columnIndex] = [...columns[columnIndex], block];
        return { ...container, columns };
    });
}

export function moveBlockToColumn(blocks, blockId, containerId, columnIndex) {
    if (blockId === containerId) return blocks;
    const location = findBlockLocation(blocks, blockId);
    if (!location) return blocks;
    if (location.block.type === "columns") return blocks;
    const { blocks: without, removed } = removeBlockFromTree(blocks, blockId);
    if (!removed) return blocks;
    return appendToColumn(without, containerId, columnIndex, removed);
}

export function moveBlockToTopLevelIndex(blocks, blockId, targetIndex) {
    const { blocks: without, removed } = removeBlockFromTree(blocks, blockId);
    if (!removed) return blocks;
    const next = [...without];
    const at = Math.max(0, Math.min(targetIndex, next.length));
    next.splice(at, 0, removed);
    return next;
}

export function newBlockId(prefix) {
    return `${prefix}-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`;
}

export function cloneBlockWithNewIds(block, prefix = "block") {
    const copy = JSON.parse(JSON.stringify(block));
    const assign = (item) => {
        item.id = newBlockId(prefix);
        if (item.type === "columns" && Array.isArray(item.columns)) {
            item.columns = item.columns.map((cell) => cell.map(assign));
        }
        return item;
    };
    return assign(copy);
}
