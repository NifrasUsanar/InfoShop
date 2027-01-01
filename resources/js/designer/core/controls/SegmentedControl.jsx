import * as React from "react";

/**
 * Compact segmented control used for alignment, paper size and weight.
 */
export default function SegmentedControl({
    options,
    value,
    onChange,
    ariaLabel,
    className = "",
}) {
    return (
        <div
            role="group"
            aria-label={ariaLabel}
            className={`inline-flex w-full rounded-lg border border-[#DDD8CE] bg-[#F4F2EE] p-0.5 ${className}`}
        >
            {options.map((option) => {
                const selected = option.value === value;
                return (
                    <button
                        key={String(option.value)}
                        type="button"
                        aria-pressed={selected}
                        onClick={() => onChange(option.value)}
                        className={`flex min-w-0 flex-1 items-center justify-center gap-1.5 rounded-md px-2 py-1.5 text-xs font-medium transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-blue-600 ${
                            selected
                                ? "bg-white text-[#20242B] shadow-[0_1px_2px_rgba(32,36,43,0.12)]"
                                : "text-[#6B6F76] hover:text-[#20242B]"
                        }`}
                    >
                        {option.icon}
                        <span className="truncate">{option.label}</span>
                    </button>
                );
            })}
        </div>
    );
}
