<script lang="ts">
  import type { FormField } from '../lib/types';
  import type { FormState } from './stores/form-state.svelte';

  import TextField from './fields/TextField.svelte';
  import TextareaField from './fields/TextareaField.svelte';
  import NumberField from './fields/NumberField.svelte';
  import EmailField from './fields/EmailField.svelte';
  import SelectField from './fields/SelectField.svelte';
  import CheckboxField from './fields/CheckboxField.svelte';
  import RadioField from './fields/RadioField.svelte';
  import ToggleField from './fields/ToggleField.svelte';
  import HiddenField from './fields/HiddenField.svelte';
  import PhoneField from './fields/PhoneField.svelte';
  import UrlField from './fields/UrlField.svelte';
  import NameField from './fields/NameField.svelte';
  import AddressField from './fields/AddressField.svelte';
  import DateField from './fields/DateField.svelte';
  import TimeField from './fields/TimeField.svelte';
  import FileUploadField from './fields/FileUploadField.svelte';
  import SectionField from './fields/SectionField.svelte';
  import HtmlField from './fields/HtmlField.svelte';
  import SpacerField from './fields/SpacerField.svelte';
  import RatingField from './fields/RatingField.svelte';
  import NpsField from './fields/NpsField.svelte';
  import SliderField from './fields/SliderField.svelte';
  import SignatureField from './fields/SignatureField.svelte';
  import RichTextField from './fields/RichTextField.svelte';
  import MatrixField from './fields/MatrixField.svelte';
  import RankingField from './fields/RankingField.svelte';
  import RepeaterField from './fields/RepeaterField.svelte';
  import ProductField from './fields/ProductField.svelte';
  import QuantityField from './fields/QuantityField.svelte';
  import CouponField from './fields/CouponField.svelte';
  import TotalField from './fields/TotalField.svelte';
  import PostTitleField from './fields/PostTitleField.svelte';
  import PostContentField from './fields/PostContentField.svelte';
  import PostImageField from './fields/PostImageField.svelte';
  import PostTaxonomyField from './fields/PostTaxonomyField.svelte';
  import PostMetaField from './fields/PostMetaField.svelte';
  import UserRegistrationField from './fields/UserRegistrationField.svelte';

  interface Props {
    field: FormField;
    formState: FormState;
  }

  let { field, formState }: Props = $props();

  const COMPONENTS: Record<string, typeof TextField> = {
    text: TextField,
    textarea: TextareaField,
    number: NumberField,
    email: EmailField,
    select: SelectField,
    checkbox: CheckboxField,
    radio: RadioField,
    toggle: ToggleField,
    hidden: HiddenField,
    phone: PhoneField,
    url: UrlField,
    name: NameField,
    address: AddressField,
    date: DateField,
    time: TimeField,
    file_upload: FileUploadField,
    section: SectionField,
    html: HtmlField,
    spacer: SpacerField,
    rating: RatingField,
    nps: NpsField,
    slider: SliderField,
    signature: SignatureField,
    rich_text: RichTextField,
    matrix: MatrixField,
    ranking: RankingField,
    repeater: RepeaterField,
    product: ProductField,
    quantity: QuantityField,
    coupon: CouponField,
    total: TotalField,
    post_title: PostTitleField,
    post_content: PostContentField,
    post_image: PostImageField,
    post_taxonomy: PostTaxonomyField,
    post_meta: PostMetaField,
    user_registration: UserRegistrationField,
  };
</script>

{#if field.type === 'page_break'}
  <!-- Page breaks handled by multi-step controller (Phase 1d) -->
{:else if field.type === 'hidden'}
  <HiddenField {field} {formState} />
{:else if COMPONENTS[field.type]}
  {@const Component = COMPONENTS[field.type]}
  <Component {field} {formState} />
{/if}
