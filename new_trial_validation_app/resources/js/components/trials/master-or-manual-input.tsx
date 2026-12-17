import { useState } from 'react';
import { Combobox } from '@/components/combobox';
import { Input } from '@/components/ui/input';
import { useTranslation } from '@/hooks/use-translation';

const OTHER = '__other__';

/**
 * Pick a value from the Machine Master, or choose "Other" and type it by hand.
 * A saved value the master no longer lists (older reports) opens as manual so
 * it is never lost. Submits one plain value under `name`.
 */
export function MasterOrManualInput({
    name,
    options,
    defaultValue,
    placeholder,
}: {
    name: string;
    options: string[];
    defaultValue: string;
    placeholder?: string;
}) {
    const { t } = useTranslation();
    const initial = defaultValue.trim();
    const [mode, setMode] = useState<'master' | 'manual'>(
        initial !== '' && !options.includes(initial) ? 'manual' : 'master',
    );
    const [value, setValue] = useState(initial);

    const comboOptions = [
        ...options.map((o) => ({ value: o, label: o })),
        { value: OTHER, label: t('line_config.master_pick.other') },
    ];

    return (
        <div className="space-y-1">
            <Combobox
                options={comboOptions}
                value={mode === 'manual' ? OTHER : value}
                onChange={(next) => {
                    if (next === OTHER) {
                        setMode('manual');
                        setValue(options.includes(value) ? '' : value);

                        return;
                    }

                    setMode('master');
                    setValue(next);
                }}
                placeholder={placeholder}
                searchPlaceholder={t('line_config.master_pick.search')}
                className="w-full"
            />
            {mode === 'manual' && (
                <Input
                    value={value}
                    onChange={(e) => setValue(e.target.value)}
                    placeholder={t(
                        'line_config.master_pick.manual_placeholder',
                    )}
                    maxLength={150}
                />
            )}
            <input type="hidden" name={name} value={value} />
        </div>
    );
}
