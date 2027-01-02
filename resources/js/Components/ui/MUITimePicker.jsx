import { AdapterDayjs } from "@mui/x-date-pickers/AdapterDayjs";
import { LocalizationProvider } from "@mui/x-date-pickers/LocalizationProvider";
import { MobileTimePicker } from "@mui/x-date-pickers/MobileTimePicker";
import "dayjs/locale/en-gb";
import dayjs from "dayjs";

export default function MUITimePicker({ name, label, value, onChange, size = "medium" }) {
    const parsedValue = value ? dayjs(`2000-01-01T${value}`) : null;
    const pickerValue = parsedValue && parsedValue.isValid() ? parsedValue : null;

    return (
        <LocalizationProvider dateAdapter={AdapterDayjs} adapterLocale="en-gb">
            <MobileTimePicker
                name={name}
                label={label}
                className="w-full"
                format="hh:mm A"
                ampm={true}
                views={['hours', 'minutes']}
                slotProps={{
                    textField: {
                        size: size,
                        fullWidth: true
                    }
                }}
                value={pickerValue}
                onChange={(newValue) =>
                    onChange(newValue ? newValue.format('HH:mm') : '')
                }
            />
        </LocalizationProvider>
    );
}
