import axios from "axios";
import { useEffect, useState } from "react";
import {
    Archive,
    Check,
    Copy,
    Download,
    KeyRound,
    Loader2,
    RefreshCw,
    ShieldOff,
    Trash2,
    UploadCloud,
} from "lucide-react";

export default function BackupFilesTab() {
    const [files, setFiles] = useState([]);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState(null);
    const [deleting, setDeleting] = useState(null);
    const [runningBackup, setRunningBackup] = useState(false);

    const [automation, setAutomation] = useState(null);
    const [automationLoading, setAutomationLoading] = useState(true);
    const [automationBusy, setAutomationBusy] = useState(false);
    const [automationError, setAutomationError] = useState(null);
    const [copied, setCopied] = useState(false);

    useEffect(() => {
        fetchFiles();
        fetchAutomation();
    }, []);

    const fetchAutomation = async () => {
        try {
            const response = await axios.get("/api/backups/automation-token");
            setAutomation(response.data || null);
        } catch (err) {
            // Only an administrator of a master manages the automation token.
            // For everyone else the section stays hidden.
            if (err.response?.status !== 403 && err.response?.status !== 404) {
                console.error("Backup automation status error:", err);
            }
            setAutomation(null);
        } finally {
            setAutomationLoading(false);
        }
    };

    const generateToken = async () => {
        if (automationBusy) return;
        if (
            automation?.enabled &&
            !confirm("Generate a new backup token? The old cron URL stops working immediately.")
        ) {
            return;
        }

        setAutomationBusy(true);
        setAutomationError(null);
        setCopied(false);

        try {
            const response = await axios.post("/api/backups/automation-token");
            setAutomation(response.data || null);
        } catch (err) {
            setAutomationError(
                err.response?.data?.message || "The backup token could not be generated."
            );
        } finally {
            setAutomationBusy(false);
        }
    };

    const revokeToken = async () => {
        if (automationBusy) return;
        if (!confirm("Revoke the backup token? The cron URL stops working immediately.")) {
            return;
        }

        setAutomationBusy(true);
        setAutomationError(null);
        setCopied(false);

        try {
            const response = await axios.delete("/api/backups/automation-token");
            setAutomation(response.data || null);
        } catch (err) {
            setAutomationError(err.response?.data?.message || "The backup token could not be revoked.");
        } finally {
            setAutomationBusy(false);
        }
    };

    const copyAutomationUrl = async () => {
        const url = automation?.url;
        if (!url) return;

        const done = () => {
            setCopied(true);
            setTimeout(() => setCopied(false), 2000);
        };

        try {
            if (navigator.clipboard?.writeText) {
                await navigator.clipboard.writeText(url);
                done();
                return;
            }
        } catch (err) {
            // Fall through to the older clipboard path.
        }

        const field = document.createElement("textarea");
        field.value = url;
        document.body.appendChild(field);
        field.select();
        try {
            document.execCommand("copy");
            done();
        } catch (err) {
            setAutomationError("The URL could not be copied. Select it and copy manually.");
        }
        document.body.removeChild(field);
    };

    const fetchFiles = async () => {
        setLoading(true);
        setError(null);
        try {
            const response = await axios.get("/api/backups");
            setFiles(response.data.files || []);
        } catch (err) {
            setError("Failed to load backup files. Please try again.");
            console.error("Backup listing error:", err);
        } finally {
            setLoading(false);
        }
    };

    const handleDelete = async (file) => {
        if (deleting) return;
        if (!confirm(`Delete backup ${file.name}? This cannot be undone.`)) {
            return;
        }

        setDeleting(file.name);
        setError(null);
        try {
            await axios.delete(`/api/backups/${encodeURIComponent(file.name)}`);
            setFiles((prev) => prev.filter((item) => item.name !== file.name));
        } catch (err) {
            const message = err.response?.data?.message || "Failed to delete backup file.";
            setError(message);
            console.error("Delete backup error:", err);
        } finally {
            setDeleting(null);
        }
    };

    const handleDownload = (file) => {
        const url = file.download_url || `/download-backup/${encodeURIComponent(file.name)}`;
        window.location.href = url;
    };

    const handleBackupNow = async () => {
        if (runningBackup) return;
        setRunningBackup(true);
        setError(null);
        try {
            const response = await axios.get("/backup-now", { responseType: "blob" });
            const blobUrl = window.URL.createObjectURL(new Blob([response.data]));
            const anchor = document.createElement("a");
            anchor.href = blobUrl;
            anchor.download = `infoshop-backup-${new Date().toISOString().replace(/[:.]/g, '-')}.zip`;
            anchor.click();
            window.URL.revokeObjectURL(blobUrl);
            await fetchFiles();
        } catch (err) {
            const message = err.response?.data?.message || err.message || "Failed to generate backup.";
            setError(message);
            console.error("Backup now error:", err);
        } finally {
            setRunningBackup(false);
        }
    };

    const formatDate = (value) => {
        if (!value) return "Unknown";
        try {
            return new Date(value).toLocaleString();
        } catch (error) {
            return value;
        }
    };

    return (
        <div className="space-y-6">
            {!automationLoading && automation && (
                <div className="bg-white border border-gray-200 rounded-lg p-4 space-y-4">
                    <div className="flex items-start gap-3">
                        <KeyRound className="w-5 h-5 text-blue-600 flex-shrink-0 mt-0.5" />
                        <div>
                            <p className="text-sm font-semibold text-gray-900">Scheduled backups (cron)</p>
                            <p className="text-xs text-gray-600 mt-1">
                                Paste this URL into cron.org (or any scheduler) to create a backup every day
                                without signing in. Keep it private - anyone with the URL can trigger a backup.
                            </p>
                        </div>
                    </div>

                    {automation.enabled ? (
                        <div className="space-y-3">
                            <div className="flex flex-col sm:flex-row gap-2">
                                <input
                                    type="text"
                                    readOnly
                                    value={automation.url}
                                    onFocus={(event) => event.target.select()}
                                    aria-label="Scheduled backup URL"
                                    className="flex-1 min-w-0 rounded-lg border border-gray-300 bg-gray-50 px-3 py-2 font-mono text-xs text-gray-800 focus:outline-none focus:ring-2 focus:ring-blue-500"
                                />
                                <button
                                    type="button"
                                    onClick={copyAutomationUrl}
                                    className="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg font-semibold text-sm flex items-center justify-center gap-2"
                                >
                                    {copied ? <Check className="w-4 h-4" /> : <Copy className="w-4 h-4" />}
                                    {copied ? "Copied" : "Copy URL"}
                                </button>
                            </div>

                            <div className="flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    onClick={generateToken}
                                    disabled={automationBusy}
                                    className="bg-amber-600 hover:bg-amber-700 disabled:bg-gray-400 text-white px-4 py-2 rounded-lg font-semibold text-sm flex items-center justify-center gap-2"
                                >
                                    {automationBusy ? (
                                        <Loader2 className="w-4 h-4 animate-spin" />
                                    ) : (
                                        <RefreshCw className="w-4 h-4" />
                                    )}
                                    Regenerate token
                                </button>
                                <button
                                    type="button"
                                    onClick={revokeToken}
                                    disabled={automationBusy}
                                    className="bg-red-600 hover:bg-red-700 disabled:bg-gray-400 text-white px-4 py-2 rounded-lg font-semibold text-sm flex items-center justify-center gap-2"
                                >
                                    <ShieldOff className="w-4 h-4" />
                                    Revoke
                                </button>
                            </div>
                        </div>
                    ) : (
                        <div className="flex flex-wrap items-center gap-3">
                            <span className="text-sm text-gray-600">
                                No automation token yet — scheduled backups are off.
                            </span>
                            <button
                                type="button"
                                onClick={generateToken}
                                disabled={automationBusy}
                                className="bg-blue-600 hover:bg-blue-700 disabled:bg-gray-400 text-white px-4 py-2 rounded-lg font-semibold text-sm flex items-center justify-center gap-2"
                            >
                                {automationBusy ? (
                                    <Loader2 className="w-4 h-4 animate-spin" />
                                ) : (
                                    <KeyRound className="w-4 h-4" />
                                )}
                                Generate token
                            </button>
                        </div>
                    )}

                    {automationError && (
                        <div className="bg-red-50 border border-red-200 rounded-lg p-3 text-sm text-red-700">
                            {automationError}
                        </div>
                    )}
                </div>
            )}

            <div className="bg-teal-50 border border-teal-200 rounded-lg p-4 flex items-start gap-3">
                <Archive className="w-5 h-5 text-teal-600 flex-shrink-0 mt-0.5" />
                <div>
                    <p className="text-sm font-semibold text-teal-900">Backup Files</p>
                    <p className="text-xs text-teal-700 mt-1">
                        Review previously generated backups, download copies, or delete old archives to reclaim disk space.
                    </p>
                </div>
            </div>

            <div className="flex flex-wrap gap-3">
                <button
                    onClick={handleBackupNow}
                    disabled={runningBackup}
                    className="bg-green-600 hover:bg-green-700 disabled:bg-gray-400 text-white px-4 py-2.5 rounded-lg font-semibold text-sm transition-colors flex items-center justify-center gap-2"
                >
                    {runningBackup ? <Loader2 className="w-4 h-4 animate-spin" /> : <UploadCloud className="w-4 h-4" />}
                    Backup Now
                </button>
                <button
                    onClick={fetchFiles}
                    disabled={loading}
                    className="bg-blue-600 hover:bg-blue-700 disabled:bg-gray-400 text-white px-4 py-2.5 rounded-lg font-semibold text-sm transition-colors flex items-center justify-center gap-2"
                >
                    {loading ? <Loader2 className="w-4 h-4 animate-spin" /> : <RefreshCw className="w-4 h-4" />}
                    Refresh List
                </button>
                <div className="text-sm text-gray-600 px-3 py-2 bg-gray-100 rounded-lg border border-gray-200">
                    {files.length} backup{files.length === 1 ? "" : "s"} available
                </div>
            </div>

            {error && (
                <div className="bg-red-50 border border-red-200 rounded-lg p-3 text-sm text-red-700">
                    {error}
                </div>
            )}

            {loading ? (
                <div className="flex items-center justify-center py-12">
                    <Loader2 className="w-8 h-8 text-blue-600 animate-spin" />
                    <span className="ml-3 text-gray-600">Loading backups...</span>
                </div>
            ) : files.length === 0 ? (
                <div className="bg-gray-50 border border-dashed border-gray-300 rounded-lg p-6 text-center">
                    <Archive className="w-10 h-10 text-gray-400 mx-auto mb-2" />
                    <p className="text-gray-500 text-sm">No backups found</p>
                    <p className="text-xs text-gray-400 mt-1">Use automation or manual backup tools to create one.</p>
                </div>
            ) : (
                <div className="space-y-3">
                    {files.map((file) => (
                        <div
                            key={file.name}
                            className="border border-gray-200 rounded-lg p-4 flex flex-col md:flex-row md:items-center gap-4"
                        >
                            <div className="flex-1 min-w-0">
                                <p className="font-semibold text-gray-900 break-words">{file.name}</p>
                                <p className="text-sm text-gray-600 mt-1">
                                    {file.size_human} • Updated {formatDate(file.last_modified)}
                                </p>
                            </div>
                            <div className="flex gap-2">
                                <button
                                    onClick={() => handleDownload(file)}
                                    className="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-lg text-sm font-semibold flex items-center gap-2"
                                >
                                    <Download className="w-4 h-4" />
                                    Download
                                </button>
                                <button
                                    onClick={() => handleDelete(file)}
                                    disabled={deleting === file.name}
                                    className="bg-red-600 hover:bg-red-700 disabled:bg-gray-400 text-white px-4 py-2 rounded-lg text-sm font-semibold flex items-center gap-2"
                                >
                                    {deleting === file.name ? (
                                        <Loader2 className="w-4 h-4 animate-spin" />
                                    ) : (
                                        <Trash2 className="w-4 h-4" />
                                    )}
                                    Delete
                                </button>
                            </div>
                        </div>
                    ))}
                </div>
            )}
        </div>
    );
}
