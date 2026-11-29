import { TestBed } from '@angular/core/testing';
import { FormBuilder } from '@angular/forms';
import { LocalizedForm } from './localized-form';

describe('LocalizedForm', () => {
  function make() {
    const form = new LocalizedForm(TestBed.inject(FormBuilder), ['title', 'summary'] as const);
    form.patch({
      'pt-BR': { title: 'Horizontes', summary: 'Pinturas' },
      en: { title: 'Horizons', summary: 'Paintings', translation_status: 'auto' } as never,
    });
    return form;
  }

  it('envia sempre o português e não envia idiomas que ninguém mexeu', () => {
    const payload = make().payload();
    expect(payload).toEqual({ 'pt-BR': { title: 'Horizontes', summary: 'Pinturas' } });
  });

  it('envia o idioma editado, com vazios como null', () => {
    const form = make();
    form.locale('es').patchValue({ title: '  Horizontes ', summary: '' });
    form.locale('en').patchValue({ summary: 'Recent paintings' });

    expect(form.payload()).toEqual({
      'pt-BR': { title: 'Horizontes', summary: 'Pinturas' },
      en: { title: 'Horizons', summary: 'Recent paintings' },
      es: { title: 'Horizontes', summary: null },
    });
  });
});
