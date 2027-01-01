import * as React from "react";
import { Button, Dialog, DialogContent, DialogTitle } from "@mui/material";
import CloseIcon from "@mui/icons-material/Close";

export default function PreviewDialog({
    open,
    onClose,
    definition,
    template,
    previewData,
    renderTemplate,
}) {
    return (
        <Dialog
            open={open}
            onClose={onClose}
            maxWidth="sm"
            fullWidth
            PaperProps={{
                sx: {
                    borderRadius: 3,
                    overflow: "hidden",
                },
            }}
        >
            <DialogTitle
                sx={{
                    display: "flex",
                    alignItems: "center",
                    justifyContent: "space-between",
                    px: 3,
                    py: 2,
                }}
            >
                <span className="text-base font-semibold">
                    {definition.previewTitle ?? "Preview"}
                </span>
                <Button
                    onClick={onClose}
                    size="small"
                    variant="outlined"
                    startIcon={<CloseIcon />}
                    sx={{ textTransform: "none" }}
                >
                    Close
                </Button>
            </DialogTitle>
            <DialogContent
                sx={{
                    p: 0,
                    borderTop: "1px solid",
                    borderColor: "divider",
                    maxHeight: "78vh",
                }}
            >
                <div
                    className="flex min-h-[420px] justify-center overflow-auto p-8"
                    style={{
                        backgroundColor: "#F4F2EE",
                        backgroundImage:
                            "radial-gradient(circle, rgba(32, 36, 43, 0.11) 1px, transparent 1px)",
                        backgroundSize: "18px 18px",
                    }}
                >
                    <div className="h-max rounded-[3px] bg-white shadow-[0_20px_50px_rgba(32,36,43,0.16),0_2px_8px_rgba(32,36,43,0.08)] ring-1 ring-black/5">
                        {renderTemplate({
                            template,
                            data: previewData,
                        })}
                    </div>
                </div>
            </DialogContent>
        </Dialog>
    );
}
