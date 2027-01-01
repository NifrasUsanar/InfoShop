import { useCallback, useEffect, useMemo, useState } from "react";
import axios from "axios";
import Swal from "sweetalert2";
import {
    appendToColumn,
    cloneBlockWithNewIds,
    findBlock,
    findBlockLocation,
    flattenBlocks,
    insertAfterBlock,
    moveBlockInSiblings,
    moveBlockToColumn as moveBlockToColumnInTree,
    moveBlockToTopLevelIndex as moveToTopLevelIndexInTree,
    removeBlockFromTree,
    updateBlockInTree,
} from "./tree";

const clone = (value) => JSON.parse(JSON.stringify(value));
const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);

/**
 * Shared document state for every template designer.
 *
 * The definition passed in owns normalization, persistence and rendering.
 * This hook only knows about a generic document with `page` and `elements`.
 */
export default function useDesignerDocument({ definition, initialTemplate }) {
    const initial = useMemo(
        () => definition.normalize(initialTemplate),
        [definition, initialTemplate]
    );

    const [template, setTemplate] = useState(initial);
    const [savedTemplate, setSavedTemplate] = useState(initial);
    const [past, setPast] = useState([]);
    const [future, setFuture] = useState([]);
    const [selectedId, setSelectedId] = useState(
        initial.elements?.[0]?.id ?? null
    );
    const [saving, setSaving] = useState(false);

    const elements = template.elements ?? [];
    const selectedElement = findBlock(elements, selectedId);
    const flatElements = useMemo(() => flattenBlocks(elements), [elements]);
    const dirty = !same(template, savedTemplate);

    const remember = useCallback((previous, next) => {
        if (same(previous, next)) return;
        setPast((items) => [...items.slice(-49), previous]);
        setFuture([]);
        setTemplate(next);
    }, []);

    const commit = useCallback(
        (producer) => {
            const next =
                typeof producer === "function" ? producer(template) : producer;
            remember(template, next);
            return next;
        },
        [template, remember]
    );

    const updateElement = useCallback(
        (id, updater) => {
            commit((current) => ({
                ...current,
                elements: updateBlockInTree(current.elements, id, updater),
            }));
        },
        [commit]
    );

    const updateStyle = useCallback(
        (key, value) => {
            if (!selectedElement) return;
            updateElement(selectedElement.id, (element) => ({
                ...element,
                style: { ...element.style, [key]: value },
            }));
        },
        [selectedElement, updateElement]
    );

    const updatePage = useCallback(
        (key, value) => {
            commit((current) => ({
                ...current,
                page: { ...current.page, [key]: value },
            }));
        },
        [commit]
    );

    const addElement = useCallback(
        (element, index) => {
            commit((current) => {
                const nextElements = [...current.elements];
                const at =
                    index === undefined || index === null
                        ? nextElements.length
                        : Math.max(0, Math.min(index, nextElements.length));
                nextElements.splice(at, 0, element);
                return { ...current, elements: nextElements };
            });
            setSelectedId(element.id);
        },
        [commit]
    );

    const addBlock = useCallback(
        (type, index) => {
            const block = definition.createBlock(type);
            addElement(block, index);
        },
        [definition, addElement]
    );

    const addBlockToColumn = useCallback(
        (containerId, columnIndex, type) => {
            if (type === "columns") return;
            const block = definition.createBlock(type);
            commit((current) => ({
                ...current,
                elements: appendToColumn(
                    current.elements,
                    containerId,
                    columnIndex,
                    block
                ),
            }));
            setSelectedId(block.id);
        },
        [definition, commit]
    );

    const duplicateElement = useCallback(
        (id) => {
            const source = findBlock(elements, id);
            if (!source) return;
            const copy = cloneBlockWithNewIds(source);
            commit((current) => {
                const result = insertAfterBlock(current.elements, id, copy);
                return { ...current, elements: result.blocks };
            });
            setSelectedId(copy.id);
        },
        [elements, commit]
    );

    const deleteElement = useCallback(
        (id) => {
            const flat = flattenBlocks(elements);
            const index = flat.findIndex((item) => item.element.id === id);
            const next = commit((current) => ({
                ...current,
                elements: removeBlockFromTree(current.elements, id).blocks,
            }));
            if (selectedId === id) {
                const fallback =
                    flat[index + 1]?.element ??
                    flat[index - 1]?.element ??
                    null;
                setSelectedId(fallback?.id ?? null);
            }
        },
        [elements, selectedId, commit]
    );

    const moveElement = useCallback(
        (id, direction) => {
            commit((current) => ({
                ...current,
                elements: moveBlockInSiblings(
                    current.elements,
                    id,
                    direction
                ),
            }));
        },
        [commit]
    );

    const moveBlockToColumn = useCallback(
        (blockId, containerId, columnIndex) => {
            commit((current) => ({
                ...current,
                elements: moveBlockToColumnInTree(
                    current.elements,
                    blockId,
                    containerId,
                    columnIndex
                ),
            }));
            setSelectedId(blockId);
        },
        [commit]
    );

    const reorderElement = useCallback(
        (from, to) => {
            const block = elements[from];
            if (!block || from === to) return;
            commit((current) => ({
                ...current,
                elements: moveToTopLevelIndexInTree(
                    current.elements,
                    block.id,
                    to
                ),
            }));
        },
        [elements, commit]
    );

    const moveBlockToTopLevelIndex = useCallback(
        (blockId, targetIndex) => {
            commit((current) => ({
                ...current,
                elements: moveToTopLevelIndexInTree(
                    current.elements,
                    blockId,
                    targetIndex
                ),
            }));
            setSelectedId(blockId);
        },
        [commit]
    );

    const undo = useCallback(() => {
        if (!past.length) return;
        const previous = past[past.length - 1];
        setPast(past.slice(0, -1));
        setFuture([template, ...future]);
        setTemplate(previous);
        if (!findBlock(previous.elements, selectedId)) {
            setSelectedId(previous.elements[0]?.id ?? null);
        }
    }, [past, future, template, selectedId]);

    const redo = useCallback(() => {
        if (!future.length) return;
        const [next, ...rest] = future;
        setFuture(rest);
        setPast([...past, template]);
        setTemplate(next);
        if (!findBlock(next.elements, selectedId)) {
            setSelectedId(next.elements[0]?.id ?? null);
        }
    }, [past, future, template, selectedId]);

    const replaceTemplate = useCallback(
        (next, { resetHistory = false } = {}) => {
            if (resetHistory) {
                setPast([]);
                setFuture([]);
                setTemplate(next);
                setSelectedId(next.elements?.[0]?.id ?? null);
                return;
            }
            remember(template, next);
            if (!findBlock(next.elements, selectedId)) {
                setSelectedId(next.elements?.[0]?.id ?? null);
            }
        },
        [template, selectedId, remember]
    );

    const applyPreset = useCallback(
        async (preset) => {
            if (dirty) {
                const result = await Swal.fire({
                    title: "Replace the current layout?",
                    text: `${preset.name} will replace the unsaved changes on this template.`,
                    showCancelButton: true,
                    confirmButtonText: "Apply preset",
                    reverseButtons: true,
                });
                if (!result.isConfirmed) return false;
            }
            const next = definition.normalize(clone(preset.template));
            remember(template, next);
            setSelectedId(next.elements?.[0]?.id ?? null);
            return true;
        },
        [definition, dirty, template, remember]
    );

    const resetTemplate = useCallback(async () => {
        const result = await Swal.fire({
            title: "Reset receipt template?",
            text: "This replaces the designer with the default receipt layout.",
            showCancelButton: true,
            confirmButtonText: "Reset",
            reverseButtons: true,
        });
        if (!result.isConfirmed) return;
        const next = definition.defaultTemplate();
        remember(template, next);
        setSelectedId(next.elements?.[0]?.id ?? null);
    }, [definition, template, remember]);

    const saveTemplate = useCallback(async () => {
        setSaving(true);
        try {
            const response = await axios.post(
                definition.storage.endpoint,
                definition.storage.payload(template)
            );
            const saved = definition.normalize(
                definition.storage.extract(response.data) ?? template
            );
            setTemplate(saved);
            setSavedTemplate(saved);
            setPast([]);
            setFuture([]);
            Swal.fire({
                title: definition.saveLabel ?? "Template saved",
                icon: "success",
                timer: 2000,
                timerProgressBar: true,
                showConfirmButton: false,
                toast: true,
                position: "bottom-start",
            });
        } catch (error) {
            Swal.fire({
                title: "Could not save template",
                text:
                    error.response?.data?.message ??
                    "Please check the template and try again.",
                icon: "error",
            });
        } finally {
            setSaving(false);
        }
    }, [definition, template]);

    useEffect(() => {
        const onKeyDown = (event) => {
            const target = event.target;
            const typing =
                target instanceof HTMLElement &&
                (target.tagName === "INPUT" ||
                    target.tagName === "TEXTAREA" ||
                    target.tagName === "SELECT" ||
                    target.isContentEditable);

            const meta = event.ctrlKey || event.metaKey;
            if (meta && event.key.toLowerCase() === "z") {
                if (typing) return;
                event.preventDefault();
                if (event.shiftKey) redo();
                else undo();
                return;
            }

            if (event.key === "Escape" && !typing) {
                setSelectedId(null);
                return;
            }

            if (
                !typing &&
                (event.key === "Delete" || event.key === "Backspace") &&
                selectedId
            ) {
                event.preventDefault();
                deleteElement(selectedId);
            }
        };

        window.addEventListener("keydown", onKeyDown);
        return () => window.removeEventListener("keydown", onKeyDown);
    }, [deleteElement, redo, selectedId, undo]);

    return {
        template,
        elements,
        flatElements,
        page: template.page,
        selectedId,
        selectedElement,
        setSelectedId,
        past,
        future,
        dirty,
        saving,
        updateElement,
        updateStyle,
        updatePage,
        addBlock,
        addBlockToColumn,
        addElement,
        duplicateElement,
        deleteElement,
        moveElement,
        moveBlockToColumn,
        moveBlockToTopLevelIndex,
        reorderElement,
        undo,
        redo,
        replaceTemplate,
        applyPreset,
        resetTemplate,
        saveTemplate,
    };
}
