import { AdapterDayjs } from "@mui/x-date-pickers/AdapterDayjs";
import { LocalizationProvider } from "@mui/x-date-pickers/LocalizationProvider";
import { DatePicker } from "@mui/x-date-pickers/DatePicker";
import "dayjs/locale/en-gb";
import dayjs from "dayjs";
import CalendarPickerIcon from "./CalendarPickerIcon";

export default function MUIDatePicker({ name, label, value, onChange, format = "DD/MM/YYYY", returnFormat = "YYYY-MM-DD", size = "medium" }) {
    const parsed = value
        ? dayjs(value, [returnFormat, "YYYY-MM-DD", "DD/MM/YYYY"])
        : null;
    const submittedValue = parsed && parsed.isValid() ? parsed.format(returnFormat) : "";

    return (
        <>
            <LocalizationProvider dateAdapter={AdapterDayjs} adapterLocale="en-gb">
                <DatePicker
                    label={label}
                    className="w-full"
                    format={format}
                    size={size}
                    slots={{ openPickerIcon: CalendarPickerIcon }}
                    slotProps={{
                        textField: {
                            size: size,
                            fullWidth: true
                        }
                    }}
                    value={parsed && parsed.isValid() ? parsed : null}
                    onChange={(newValue) =>
                        onChange(newValue ? newValue.format(returnFormat) : "")
                    }
                />
            </LocalizationProvider>
            {/* DatePicker's visible input holds the display format (DD/MM/YYYY);
                forms posted through FormData need the ISO value under the field name. */}
            {name && (
                <input type="hidden" name={name} value={submittedValue} />
            )}
        </>
    );
}
