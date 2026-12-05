import { Routes } from '@angular/router';
import { authGuard, guestGuard, unsavedChangesGuard } from './core/auth/guards';

const t = (title: string) => `${title} — Painel Taigo Meireles`;

export const routes: Routes = [
  // Acesso
  {
    path: 'entrar',
    title: t('Entrar'),
    canActivate: [guestGuard],
    loadComponent: () => import('./features/auth/login-page').then((m) => m.LoginPage),
  },
  {
    path: 'esqueci-a-senha',
    title: t('Esqueci minha senha'),
    canActivate: [guestGuard],
    loadComponent: () => import('./features/auth/forgot-password-page').then((m) => m.ForgotPasswordPage),
  },
  {
    path: 'redefinir-senha',
    title: t('Nova senha'),
    data: { mode: 'reset' },
    loadComponent: () => import('./features/auth/set-password-page').then((m) => m.SetPasswordPage),
  },
  {
    path: 'definir-senha',
    title: t('Definir senha'),
    data: { mode: 'invite' },
    loadComponent: () => import('./features/auth/set-password-page').then((m) => m.SetPasswordPage),
  },

  // Área autenticada
  {
    path: '',
    canActivate: [authGuard],
    loadComponent: () => import('./layout/shell').then((m) => m.Shell),
    children: [
      { path: '', pathMatch: 'full', redirectTo: 'dashboard' },
      {
        path: 'dashboard',
        title: t('Dashboard'),
        loadComponent: () => import('./features/dashboard/dashboard-page').then((m) => m.DashboardPage),
      },
      {
        path: 'obras',
        title: t('Obras'),
        loadComponent: () => import('./features/artworks/artwork-list-page').then((m) => m.ArtworkListPage),
      },
      {
        path: 'obras/nova',
        title: t('Nova obra'),
        canDeactivate: [unsavedChangesGuard],
        loadComponent: () => import('./features/artworks/artwork-editor-page').then((m) => m.ArtworkEditorPage),
      },
      {
        path: 'obras/:id',
        title: t('Editar obra'),
        canDeactivate: [unsavedChangesGuard],
        loadComponent: () => import('./features/artworks/artwork-editor-page').then((m) => m.ArtworkEditorPage),
      },
      {
        path: 'mensagens',
        title: t('Mensagens'),
        loadComponent: () => import('./features/messages/messages-page').then((m) => m.MessagesPage),
      },
      {
        path: 'mensagens/:id',
        title: t('Mensagem'),
        loadComponent: () => import('./features/messages/messages-page').then((m) => m.MessagesPage),
      },
      {
        path: 'configuracoes/contato',
        title: t('Contato'),
        loadComponent: () => import('./features/settings/contact-settings-page').then((m) => m.ContactSettingsPage),
      },
      {
        path: 'configuracoes/respostas-automaticas',
        title: t('Respostas automáticas'),
        loadComponent: () => import('./features/settings/auto-replies-page').then((m) => m.AutoRepliesPage),
      },
      {
        path: 'configuracoes/site',
        title: t('Site'),
        canDeactivate: [unsavedChangesGuard],
        loadComponent: () => import('./features/settings/site-settings-page').then((m) => m.SiteSettingsPage),
      },
      {
        path: 'configuracoes/manutencao',
        title: t('Manutenção'),
        canDeactivate: [unsavedChangesGuard],
        loadComponent: () => import('./features/settings/maintenance-page').then((m) => m.MaintenancePage),
      },
      {
        path: 'paginas',
        title: t('Páginas'),
        loadComponent: () => import('./features/pages/pages-list-page').then((m) => m.PagesListPage),
      },
      {
        path: 'paginas/:key',
        title: t('Editar página'),
        canDeactivate: [unsavedChangesGuard],
        loadComponent: () => import('./features/pages/page-editor-page').then((m) => m.PageEditorPage),
      },
      {
        path: 'exposicoes',
        title: t('Exposições'),
        loadComponent: () => import('./features/exhibitions/exhibitions-list-page').then((m) => m.ExhibitionsListPage),
      },
      {
        path: 'exposicoes/nova',
        title: t('Nova exposição'),
        canDeactivate: [unsavedChangesGuard],
        loadComponent: () => import('./features/exhibitions/exhibition-editor-page').then((m) => m.ExhibitionEditorPage),
      },
      {
        path: 'exposicoes/:id',
        title: t('Editar exposição'),
        canDeactivate: [unsavedChangesGuard],
        loadComponent: () => import('./features/exhibitions/exhibition-editor-page').then((m) => m.ExhibitionEditorPage),
      },
      {
        path: 'atelie',
        title: t('Ateliê'),
        loadComponent: () => import('./features/studio/studio-page').then((m) => m.StudioPage),
      },
      {
        path: 'imprensa',
        title: t('Imprensa'),
        loadComponent: () => import('./features/press/press-list-page').then((m) => m.PressListPage),
      },
      {
        path: 'imprensa/novo',
        title: t('Novo item de imprensa'),
        canDeactivate: [unsavedChangesGuard],
        loadComponent: () => import('./features/press/press-editor-page').then((m) => m.PressEditorPage),
      },
      {
        path: 'imprensa/:id',
        title: t('Editar item de imprensa'),
        canDeactivate: [unsavedChangesGuard],
        loadComponent: () => import('./features/press/press-editor-page').then((m) => m.PressEditorPage),
      },
      {
        path: 'midia',
        title: t('Mídia'),
        loadComponent: () => import('./features/media/media-page').then((m) => m.MediaPage),
      },
      {
        path: 'traducoes',
        title: t('Traduções'),
        loadComponent: () => import('./features/translations/translations-page').then((m) => m.TranslationsPage),
      },
      {
        path: 'seo',
        title: t('SEO'),
        loadComponent: () => import('./features/seo/seo-page').then((m) => m.SeoPage),
      },
      {
        path: 'series',
        title: t('Séries'),
        data: { kind: 'series', title: 'Séries', noun: 'série' },
        loadComponent: () => import('./features/taxonomies/taxonomy-page').then((m) => m.TaxonomyPage),
      },
      {
        path: 'tecnicas',
        title: t('Técnicas'),
        data: { kind: 'techniques', title: 'Técnicas', noun: 'técnica' },
        loadComponent: () => import('./features/taxonomies/taxonomy-page').then((m) => m.TaxonomyPage),
      },
      {
        path: 'categorias',
        title: t('Categorias'),
        data: { kind: 'categories', title: 'Categorias', noun: 'categoria' },
        loadComponent: () => import('./features/taxonomies/taxonomy-page').then((m) => m.TaxonomyPage),
      },
      {
        path: 'administradores',
        title: t('Administradores'),
        loadComponent: () => import('./features/admins/admins-page').then((m) => m.AdminsPage),
      },
      {
        path: 'minha-conta',
        title: t('Minha conta'),
        canDeactivate: [unsavedChangesGuard],
        loadComponent: () => import('./features/account/account-page').then((m) => m.AccountPage),
      },
    ],
  },
  { path: '**', redirectTo: 'dashboard' },
];
