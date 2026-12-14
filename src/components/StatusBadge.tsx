import { t, type Dict } from '../i18n';
import type { Status } from '../lib/types';

export default function StatusBadge({ status }: { status: Status }) {
  return <span className={`badge ${status}`}>{t(`status_${status}` as keyof Dict)}</span>;
}
