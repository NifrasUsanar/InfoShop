import * as React from "react";

/**
 * Shared spacing and heading treatment for every inspector panel.
 */
export default function InspectorSection({ title, children, className = "" }) {
    return (
        <section
            className={`border-t border-[#ECE8E1] pt-5 first:border-t-0 first:pt-0 ${className}`}
        >
            <h4 className="mb-3 text-[11px] font-semibold tracking-[0.01em] text-[#6B6F76]">
                {title}
            </h4>
            <div className="flex flex-col gap-5">{children}</div>
        </section>
    );
}
