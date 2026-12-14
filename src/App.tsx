import { useEffect } from 'react';
import Layout from './components/Layout';
import { useLang } from './i18n';
import { useRoute } from './lib/router';
import { loadSession, useSession } from './lib/session';
import Dashboard from './pages/Dashboard';
import Discounts from './pages/Discounts';
import Customer from './pages/Customer';
import Entry from './pages/Entry';
import Print from './pages/Print';
import Prices from './pages/Prices';
import QuoteDetail from './pages/QuoteDetail';
import QuoteEdit from './pages/QuoteEdit';
import Settings from './pages/Settings';
import { navigate } from './lib/router';

export default function App() {
  useLang(); // re-render everything when the language changes
  const route = useRoute();
  const s = useSession();
  useEffect(() => { void loadSession(); }, []);

  const staff = !['entry', 'customer', 'customer-print'].includes(route.name);
  useEffect(() => { if (s.loaded && !s.role && staff) navigate('/'); }, [s.loaded, s.role, staff]);

  let page;
  switch (route.name) {
    case 'quotes': page = <Dashboard />; break;
    case 'new': page = <QuoteEdit id={null} key="new" />; break;
    case 'edit': page = <QuoteEdit id={route.id} key={`e${route.id}`} />; break;
    case 'quote': page = <QuoteDetail id={route.id} key={route.id} />; break;
    case 'prices': page = <Prices />; break;
    case 'settings': page = <Settings />; break;
    case 'discounts': page = <Discounts />; break;
    case 'print': page = <Print id={route.id} key={route.id} />; break;
    case 'customer': page = <Customer keyStr={route.key} key={route.key} />; break;
    case 'customer-print': page = <Print keyStr={route.key} key={route.key} />; break;
    default: page = <Entry />;
  }
  if (staff && !s.role) page = null;
  return <Layout route={route}>{s.loaded ? page : null}</Layout>;
}
