import * as React from "react";

const HEX = /^#[0-9a-f]{6}$/i;

export default function ColorField({
    label,
    value,
    fallback = "#000000",
    onChange,
    placeholder,
}) {
    const current = value || "";
    const picker = HEX.test(current) ? current : fallback;

    return (
        <label className="block">
            {label && (
                <span className="mb-1.5 block text-xs font-medium text-[#59606B]">
                    {label}
                </span>
            )}
            <div className="flex items-center gap-2">
                <span
                    className="relative inline-flex h-10 w-10 shrink-0 overflow-hidden rounded-lg border border-[#DDD8CE]"
                    style={{ backgroundColor: picker }}
                >
                    <input
                        type="color"
                        aria-label={label ? `Choose ${label.toLowerCase()}` : "Choose colour"}
                        value={picker}
                        onChange={(event) => onChange(event.target.value)}
                        className="absolute inset-0 h-full w-full cursor-pointer border-0 bg-transparent p-0 opacity-0"
                    />
                </span>
                <input
                    type="text"
                    value={current}
                    placeholder={placeholder}
                    onChange={(event) => onChange(event.target.value)}
                    className="h-10 min-w-0 flex-1 rounded-lg border border-[#DDD8CE] bg-white px-3 py-0 text-sm text-[#20242B] outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                />
            </div>
        </label>
    );
}
