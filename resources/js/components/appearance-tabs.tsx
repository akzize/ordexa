import { Monitor, Moon, Sun } from 'lucide-react';
import OptionTabs from '@/components/option-tabs';
import { useAppearance } from '@/hooks/use-appearance';
import { useTranslation } from '@/hooks/use-translation';

export default function AppearanceTabs({ className }: { className?: string }) {
    const { appearance, updateAppearance } = useAppearance();
    const { t } = useTranslation();

    return (
        <OptionTabs
            label={t('appearance.theme')}
            value={appearance}
            onChange={updateAppearance}
            className={className}
            options={[
                { value: 'light', icon: Sun, label: t('appearance.light') },
                { value: 'dark', icon: Moon, label: t('appearance.dark') },
                {
                    value: 'system',
                    icon: Monitor,
                    label: t('appearance.system'),
                },
            ]}
        />
    );
}
