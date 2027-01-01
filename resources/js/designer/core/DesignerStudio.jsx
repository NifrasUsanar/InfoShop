import * as React from "react";
import { useMemo, useState } from "react";
import useDesignerDocument from "./useDesignerDocument";
import DesignerTopBar from "./DesignerTopBar";
import BlockLibrary from "./BlockLibrary";
import CanvasStage from "./CanvasStage";
import InspectorPanel from "./InspectorPanel";
import PreviewDialog from "./PreviewDialog";

const FALLBACK_FONTS = [
    { label: "Arial", fontFamily: "Arial, sans-serif" },
    { label: "Courier New", fontFamily: "'Courier New', monospace" },
    { label: "Consolas", fontFamily: "Consolas, monospace" },
];

export default function DesignerStudio({
    definition,
    initialTemplate,
    settings = {},
    fontOptions = [],
}) {
    const editor = useDesignerDocument({ definition, initialTemplate });
    const [zoom, setZoom] = useState(100);
    const [dropTarget, setDropTarget] = useState(null);
    const [previewOpen, setPreviewOpen] = useState(false);

    const fonts = fontOptions?.length ? fontOptions : FALLBACK_FONTS;
    const previewData = useMemo(
        () => definition.sampleData(settings || {}),
        [definition, settings]
    );

    const handleDropIntoColumn = (event, containerId, columnIndex) => {
        event.preventDefault();
        event.stopPropagation();
        setDropTarget(null);

        const payload = event.dataTransfer.getData("text/plain") || "";

        if (payload.startsWith("new:")) {
            const type = payload.slice(4);
            if (type !== "columns") {
                editor.addBlockToColumn(containerId, columnIndex, type);
            }
            return;
        }

        if (payload.startsWith("moveid:")) {
            editor.moveBlockToColumn(
                payload.slice(7),
                containerId,
                columnIndex
            );
        }
    };

    const renderTemplate = ({ template, data, renderBlockWrapper }) =>
        definition.renderTemplate({
            template,
            data,
            renderBlockWrapper,
            onDropIntoColumn: handleDropIntoColumn,
        });

    const handleDrop = (event, targetIndex) => {
        event.preventDefault();
        event.stopPropagation();
        setDropTarget(null);

        const payload = event.dataTransfer.getData("text/plain") || "";

        if (payload.startsWith("new:")) {
            editor.addBlock(payload.slice(4), targetIndex);
            return;
        }

        if (payload.startsWith("move:")) {
            const from = Number(payload.slice(5));
            if (
                Number.isInteger(from) &&
                from >= 0 &&
                from < editor.elements.length
            ) {
                editor.reorderElement(from, targetIndex);
            }
        }

        if (payload.startsWith("moveid:")) {
            editor.moveBlockToTopLevelIndex(payload.slice(7), targetIndex);
        }
    };

    const onPageWidthChange = (value) => {
        editor.updatePage(definition.pageWidthKey ?? "width_mm", value);
    };

    return (
        <div className="rounded-2xl border border-[#E7E3DC] bg-[#F7F5F2] p-3 sm:p-4">
            <div className="flex flex-col gap-3">
                <DesignerTopBar
                    definition={definition}
                    template={editor.template}
                    dirty={editor.dirty}
                    saving={editor.saving}
                    canUndo={editor.past.length > 0}
                    canRedo={editor.future.length > 0}
                    zoom={zoom}
                    setZoom={setZoom}
                    onUndo={editor.undo}
                    onRedo={editor.redo}
                    onPreview={() => setPreviewOpen(true)}
                    onReset={editor.resetTemplate}
                    onSave={editor.saveTemplate}
                    onPageWidthChange={onPageWidthChange}
                />

                <div className="grid grid-cols-1 items-start gap-3 lg:grid-cols-[250px_minmax(0,1fr)] xl:grid-cols-[260px_minmax(0,1fr)_320px]">
                    <div className="lg:col-start-1 lg:row-span-2 lg:row-start-1 xl:row-span-1">
                        <BlockLibrary
                            definition={definition}
                            editor={editor}
                            previewData={previewData}
                            renderTemplate={renderTemplate}
                        />
                    </div>

                    <div className="min-w-0 lg:col-start-2 lg:row-start-1">
                        <CanvasStage
                            definition={definition}
                            editor={editor}
                            renderTemplate={renderTemplate}
                            previewData={previewData}
                            zoom={zoom}
                            dropTarget={dropTarget}
                            setDropTarget={setDropTarget}
                            onDrop={handleDrop}
                        />
                    </div>

                    <div className="min-w-0 lg:col-span-2 lg:row-start-2 xl:col-span-1 xl:col-start-3 xl:row-start-1">
                        <InspectorPanel
                            definition={definition}
                            editor={editor}
                            fonts={fonts}
                        />
                    </div>
                </div>
            </div>

            <PreviewDialog
                open={previewOpen}
                onClose={() => setPreviewOpen(false)}
                definition={definition}
                template={editor.template}
                previewData={previewData}
                renderTemplate={renderTemplate}
            />
        </div>
    );
}
