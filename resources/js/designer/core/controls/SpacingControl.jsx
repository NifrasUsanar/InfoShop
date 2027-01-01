import * as React from "react";
import { Link as LinkIcon, Unlink as UnlinkIcon } from "lucide-react";

const SIDES = [
    ["top", "Top"],
    ["right", "Right"],
    ["bottom", "Bottom"],
    ["left", "Left"],
];

const clean = (value) => (value === null || value === undefined ? "" : value);

export default function SpacingControl({
    label,
    values = {},
    onChange,
    min,
    step = 1,
}) {
    const normalized = SIDES.map(([side]) => clean(values[side]));
    const allEqual = new Set(normalized).size <= 1;
    const [linked, setLinked] = React.useState(allEqual);

    const setSide = (side, raw) => {
        const value = raw === "" ? "" : Number(raw);
        if (linked) {
            onChange({ top: value, right: value, bottom: value, left: value });
            return;
        }
        onChange({
            top: clean(values.top),
            right: clean(values.right),
            bottom: clean(values.bottom),
            left: clean(values.left),
            [side]: value,
        });
    };

    const toggleLinked = () => {
        const nextLinked = !linked;
        if (nextLinked) {
            const base =
                SIDES.map(([side]) => clean(values[side])).find(
                    (value) => value !== ""
                ) ?? 0;
            onChange({ top: base, right: base, bottom: base, left: base });
        }
        setLinked(nextLinked);
    };

    return (
        <div>
            <div className="mb-2 flex items-center justify-between gap-2">
                <span className="text-xs font-medium text-[#59606B]">
                    {label}
                </span>
                <button
                    type="button"
                    onClick={toggleLinked}
                    aria-label={
                        linked ? `Unlink ${label} sides` : `Link ${label} sides`
                    }
                    aria-pressed={linked}
                    title={linked ? "Unlink sides" : "Link sides"}
                    className={`inline-flex h-6 w-6 items-center justify-center rounded-md border transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-blue-600 ${
                        linked
                            ? "border-blue-200 bg-blue-50 text-blue-600"
                            : "border-[#DDD8CE] bg-white text-[#8A8F98] hover:text-[#20242B]"
                    }`}
                >
                    {linked ? <LinkIcon size={13} /> : <UnlinkIcon size={13} />}
                </button>
            </div>
            <div className="grid grid-cols-4 gap-1.5">
                {SIDES.map(([side, sideLabel]) => (
                    <label key={side} className="min-w-0">
                        <span className="mb-1 block text-[9px] font-medium text-[#8A8F98]">
                            {sideLabel}
                        </span>
                        <input
                            type="number"
                            step={step}
                            min={min}
                            value={clean(values[side])}
                            placeholder="0"
                            aria-label={`${label} ${sideLabel.toLowerCase()}`}
                            onChange={(event) =>
                                setSide(side, event.target.value)
                            }
                            className="h-8 w-full min-w-0 rounded-md border border-[#DDD8CE] bg-white px-1 text-center text-xs tabular-nums text-[#20242B] outline-none placeholder:text-[#B3B7BE] focus:border-blue-500 focus:ring-2 focus:ring-blue-500/15"
                        />
                    </label>
                ))}
            </div>
        </div>
    );
}
