import { Rows2, Rows4 } from 'lucide-react';
import OptionTabs from '@/components/option-tabs';
import { useDensity } from '@/hooks/use-density';
import { useTranslation } from '@/hooks/use-translation';

export default function DensityTabs({
    className,
    size,
}: {
    className?: string;
    size?: 'default' | 'sm';
}) {
    const { density, updateDensity } = useDensity();
    const { t } = useTranslation();

    return (
        <OptionTabs
            label={t('density.title')}
            value={density}
            onChange={updateDensity}
            className={className}
            size={size}
            options={[
                {
                    value: 'comfortable',
                    icon: Rows2,
                    label: t('density.comfortable'),
                },
                { value: 'compact', icon: Rows4, label: t('density.compact') },
            ]}
        />
    );
}
