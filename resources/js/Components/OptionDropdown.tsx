import CreatableSelect, {
    type CreatableOption,
} from '@/Components/CreatableSelect';

type OptionDropdownProps = {
    id: string;
    label: string;
    value: string;
    options: CreatableOption[];
    onChange: (id: string, option?: CreatableOption) => void;
    placeholder?: string;
    hint?: string;
    error?: string;
};

export default function OptionDropdown({
    id,
    label,
    value,
    options,
    onChange,
    placeholder = 'Select',
    hint,
    error,
}: OptionDropdownProps) {
    return (
        <CreatableSelect
            id={id}
            label={label}
            value={value}
            options={options}
            popup
            allowCreate={false}
            placeholder={placeholder}
            hint={hint}
            error={error}
            onChange={onChange}
        />
    );
}
